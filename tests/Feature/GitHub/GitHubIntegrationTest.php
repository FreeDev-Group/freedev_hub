<?php

namespace Tests\Feature\GitHub;

use App\Enums\GitHubActivityType;
use App\Enums\HealthStatus;
use App\Enums\SyncStatus;
use App\Enums\WorkStatus;
use App\Jobs\SyncGitHubRepository;
use App\Livewire\Progress\Show as ProgressCard;
use App\Livewire\Projects\Activity;
use App\Livewire\Projects\Settings as ProjectSettings;
use App\Livewire\Settings\GitHub as GitHubSettings;
use App\Livewire\System\Integrations;
use App\Models\GitHubAccount;
use App\Models\GitHubActivity;
use App\Models\GitHubSyncRun;
use App\Models\IntegrationSetting;
use App\Models\Project;
use App\Models\Repository;
use App\Models\Review;
use App\Models\SkillAssessment;
use App\Models\Submission;
use App\Models\Task;
use App\Models\User;
use App\Services\GitHub\RateLimited;
use App\Services\GitHub\RepositorySynchronizer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;
use Tests\TestCase;

class GitHubIntegrationTest extends TestCase
{
    use RefreshDatabase;

    private const SECRET = 'whsec-0123456789abcdef';

    private function enable(bool $enabled = true): IntegrationSetting
    {
        openssl_pkey_export(openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]), $pem);

        return IntegrationSetting::create([
            'provider' => 'github',
            'enabled' => $enabled,
            'config' => ['app_id' => '42', 'client_id' => 'Iv1.client'],
            'secrets' => ['private_key' => $pem, 'webhook_secret' => self::SECRET, 'client_secret' => 'client-secret-value'],
            'status' => HealthStatus::Unknown,
        ]);
    }

    private function webhook(string $event, array $payload, ?string $secret = self::SECRET, string $delivery = 'd-1')
    {
        $body = json_encode($payload);
        $headers = ['X-GitHub-Event' => $event, 'X-GitHub-Delivery' => $delivery, 'Content-Type' => 'application/json'];
        if ($secret !== null) {
            $headers['X-Hub-Signature-256'] = 'sha256='.hash_hmac('sha256', $body, $secret);
        }

        return $this->call('POST', route('github.webhook'), [], [], [], $this->transformHeadersToServerVars($headers), $body);
    }

    /**
     * @return array{0: Project, 1: Repository, 2: User}
     */
    private function linkedProject(): array
    {
        $mentee = User::factory()->mentee()->create();
        $project = Project::factory()->withLead()->withMentees([$mentee])->create();
        $repository = $project->repositories()->create(['provider' => 'github', 'full_name' => 'FreeDev/Hub']);
        GitHubAccount::create(['user_id' => $mentee->id, 'github_id' => 1001, 'login' => 'mentee-gh', 'verified_at' => now()]);

        return [$project, $repository, $mentee];
    }

    private function fakeGitHubApi(): void
    {
        $sha = str_repeat('a', 40);

        Http::fake([
            'api.github.com/repos/FreeDev/Hub/installation' => Http::response(['id' => 77]),
            'api.github.com/app/installations/77/access_tokens' => Http::response(['token' => 'ghs_installation_token']),
            'api.github.com/repos/FreeDev/Hub/commits*' => Http::response([
                ['sha' => $sha, 'html_url' => "https://github.com/FreeDev/Hub/commit/{$sha}", 'author' => ['id' => 1001, 'login' => 'mentee-gh'],
                    'commit' => ['message' => "Add login form\n\nDetails", 'author' => ['date' => now()->subDay()->toIso8601String()]]],
            ]),
            'api.github.com/repos/FreeDev/Hub/issues*' => Http::response([
                ['id' => 5001, 'number' => 3, 'title' => 'Bug', 'state' => 'open', 'user' => ['id' => 1001, 'login' => 'mentee-gh'], 'html_url' => 'https://github.com/FreeDev/Hub/issues/3', 'created_at' => now()->subDay()->toIso8601String()],
                ['id' => 6001, 'number' => 4, 'title' => 'PR as issue', 'pull_request' => ['url' => 'x'], 'created_at' => now()->toIso8601String()],
            ]),
            'api.github.com/repos/FreeDev/Hub/pulls/4/reviews*' => Http::response([
                ['id' => 7001, 'user' => ['id' => 2002, 'login' => 'reviewer'], 'state' => 'APPROVED', 'html_url' => 'https://github.com/FreeDev/Hub/pull/4#r1', 'submitted_at' => now()->toIso8601String()],
                ['id' => 7002, 'user' => ['id' => 2002, 'login' => 'reviewer'], 'state' => 'PENDING', 'submitted_at' => null],
            ]),
            'api.github.com/repos/FreeDev/Hub/pulls*' => Http::response([
                ['id' => 6001, 'number' => 4, 'title' => 'Login form', 'state' => 'closed', 'merged_at' => now()->toIso8601String(), 'user' => ['id' => 1001, 'login' => 'mentee-gh'], 'html_url' => 'https://github.com/FreeDev/Hub/pull/4', 'created_at' => now()->subDay()->toIso8601String(), 'updated_at' => now()->toIso8601String()],
            ]),
            'api.github.com/repos/FreeDev/Hub' => Http::response(['id' => 999, 'default_branch' => 'main', 'private' => true]),
        ]);
    }

    public function test_webhook_requires_enabled_integration_and_valid_signature(): void
    {
        $payload = ['repository' => ['full_name' => 'FreeDev/Hub']];

        $this->webhook('issues', $payload)->assertNotFound();

        $this->enable();
        $this->webhook('issues', $payload, secret: null)->assertUnauthorized();
        $this->webhook('issues', $payload, secret: 'wrong-secret-0123456789')->assertUnauthorized();
        $this->webhook('ping', ['zen' => 'hi'])->assertOk()->assertJson(['status' => 'pong']);
        $this->webhook('star', $payload)->assertStatus(202)->assertJson(['status' => 'ignored']);
    }

    public function test_signed_webhooks_record_deduplicated_activity(): void
    {
        $this->enable();
        [, $repository, $mentee] = $this->linkedProject();

        $push = [
            'repository' => ['full_name' => 'freedev/hub'], // case-insensitive match
            'installation' => ['id' => 77],
            'sender' => ['id' => 1001, 'login' => 'mentee-gh'],
            'commits' => [['id' => str_repeat('b', 40), 'message' => "Fix bug\nmore", 'timestamp' => now()->toIso8601String(), 'url' => 'https://github.com/FreeDev/Hub/commit/b', 'author' => ['username' => 'mentee-gh']]],
        ];

        $this->webhook('push', $push)->assertStatus(202);
        $this->webhook('push', $push)->assertOk()->assertJson(['status' => 'duplicate']); // same delivery id
        $this->webhook('push', $push, delivery: 'd-2')->assertStatus(202); // redelivered event, same commit

        $commit = GitHubActivity::sole();
        $this->assertSame(GitHubActivityType::Commit, $commit->type);
        $this->assertSame('Fix bug', $commit->title);
        $this->assertSame(1001, $commit->actor_github_id);
        $this->assertSame(77, $repository->fresh()->installation_id);
        $this->assertTrue($commit->account->user->is($mentee));
        $this->assertSame('webhook', GitHubSyncRun::latest('id')->first()->trigger);

        $this->webhook('pull_request', ['action' => 'closed', 'repository' => ['full_name' => 'FreeDev/Hub'], 'pull_request' => ['id' => 9, 'number' => 2, 'title' => 'PR', 'state' => 'closed', 'merged_at' => now()->toIso8601String(), 'user' => ['id' => 1001, 'login' => 'mentee-gh'], 'html_url' => 'https://github.com/FreeDev/Hub/pull/2', 'created_at' => now()->toIso8601String()]], delivery: 'd-3');
        $this->assertSame('merged', GitHubActivity::where('type', 'pull_request')->sole()->state);

        // Repositories no project links are ignored.
        $this->webhook('issues', ['repository' => ['full_name' => 'Other/Repo'], 'issue' => ['id' => 1, 'title' => 'x']], delivery: 'd-4');
        $this->assertSame(2, GitHubActivity::count());
    }

    public function test_github_activity_never_validates_work_or_competencies(): void
    {
        $this->enable();
        [$project, , $mentee] = $this->linkedProject();
        $task = Task::factory()->for($project)->status(WorkStatus::InProgress)->assignedTo($mentee)->create(['title' => 'Login form']);

        $pull = ['id' => 9, 'number' => 2, 'title' => 'Login form', 'state' => 'closed', 'merged_at' => now()->toIso8601String(), 'user' => ['id' => 1001, 'login' => 'mentee-gh'], 'html_url' => 'https://github.com/FreeDev/Hub/pull/2', 'created_at' => now()->toIso8601String()];
        $this->webhook('pull_request', ['action' => 'closed', 'repository' => ['full_name' => 'FreeDev/Hub'], 'pull_request' => $pull], delivery: 'p-1');
        $this->webhook('pull_request_review', ['action' => 'submitted', 'repository' => ['full_name' => 'FreeDev/Hub'], 'pull_request' => $pull, 'review' => ['id' => 3, 'state' => 'approved', 'user' => ['id' => 5, 'login' => 'lead'], 'submitted_at' => now()->toIso8601String()]], delivery: 'p-2');

        $this->assertSame(2, GitHubActivity::count());
        $this->assertSame(WorkStatus::InProgress, $task->fresh()->status);
        $this->assertNull($task->fresh()->validated_at);
        $this->assertSame(0, Submission::count() + Review::count() + SkillAssessment::count());
    }

    public function test_repository_synchronization_is_incremental_and_idempotent(): void
    {
        $this->enable();
        [, $repository] = $this->linkedProject();
        $this->fakeGitHubApi();

        $run = app(RepositorySynchronizer::class)->sync($repository, 'manual');

        $this->assertSame(SyncStatus::Succeeded, $run->status);
        $this->assertEquals(['commits' => 1, 'issues' => 1, 'pull_requests' => 1, 'reviews' => 1], $run->counts);
        $repository->refresh();
        $this->assertSame([77, 999, 'main', true, SyncStatus::Succeeded], [$repository->installation_id, $repository->github_id, $repository->default_branch, $repository->is_private, $repository->sync_status]);
        $this->assertNotNull($repository->last_synced_at);
        $this->assertSame('Add login form', GitHubActivity::where('type', 'commit')->value('title'));
        $this->assertSame('approved', GitHubActivity::where('type', 'review')->value('state'));

        Http::assertSent(fn ($r) => $r->url() === 'https://api.github.com/repos/FreeDev/Hub' && $r->header('Authorization')[0] === 'Bearer ghs_installation_token');
        Http::assertSent(fn ($r) => str_contains($r->url(), '/commits?') && str_contains(urldecode($r->url()), 'since='));

        app(RepositorySynchronizer::class)->sync($repository->fresh(), 'scheduled');
        $this->assertSame(4, GitHubActivity::count());
        $this->assertSame(2, GitHubSyncRun::where('status', 'succeeded')->count());
        Http::assertSentCount(12); // 7 + 5: installation token reused, installation id remembered
    }

    public function test_synchronization_errors_are_recorded_without_secrets(): void
    {
        $this->enable();
        [, $repository] = $this->linkedProject();

        Http::fake(['api.github.com/repos/FreeDev/Hub/installation' => Http::response(['message' => 'Not Found'], 404)]);
        $run = app(RepositorySynchronizer::class)->sync($repository, 'manual');

        $this->assertSame(SyncStatus::Failed, $run->status);
        $this->assertStringContainsString('not installed', $run->error);
        $this->assertSame(SyncStatus::Failed, $repository->fresh()->sync_status);

        Http::fake(['api.github.com/*' => Http::response([], 403, ['X-RateLimit-Remaining' => '0', 'X-RateLimit-Reset' => (string) (time() + 120)])]);
        $repository->forceFill(['installation_id' => 77])->save();

        try {
            app(RepositorySynchronizer::class)->sync($repository->fresh(), 'scheduled');
            $this->fail('Rate limit not raised.');
        } catch (RateLimited $e) {
            $this->assertGreaterThanOrEqual(60, $e->retryAfter);
        }

        $this->assertStringNotContainsString('client-secret-value', GitHubSyncRun::pluck('error')->join(' '));
        $this->assertSame(2, GitHubSyncRun::where('status', 'failed')->count());
    }

    public function test_scheduled_reconciliation_queues_every_repository_only_when_enabled(): void
    {
        Queue::fake();
        $this->linkedProject();

        $this->artisan('github:sync')->assertSuccessful();
        Queue::assertNothingPushed();

        $this->enable();
        $this->artisan('github:sync')->expectsOutputToContain('1 repository')->assertSuccessful();
        Queue::assertPushed(SyncGitHubRepository::class, fn ($job) => $job->trigger === 'scheduled');
    }

    public function test_lead_can_trigger_sync_and_linking_queues_first_sync(): void
    {
        Queue::fake();
        $this->enable();
        [$project, $repository] = $this->linkedProject();
        $lead = $project->leads()->first();

        Livewire::actingAs($lead)->test(ProjectSettings::class, ['project' => $project])
            ->call('syncRepository', $repository->id)
            ->set('repository', 'https://github.com/freedev/HUB.git')
            ->call('addRepository')->assertHasErrors('repository') // case-insensitive duplicate
            ->set('repository', 'freedev/other')
            ->call('addRepository')->assertHasNoErrors();

        Queue::assertPushed(SyncGitHubRepository::class, 2);
        Queue::assertPushed(SyncGitHubRepository::class, fn ($job) => $job->trigger === 'linked');
    }

    public function test_account_linking_uses_verified_oauth_identity(): void
    {
        $this->enable();
        $user = User::factory()->mentee()->create();

        $redirect = $this->actingAs($user)->get(route('github.connect'));
        $redirect->assertRedirectContains('https://github.com/login/oauth/authorize?client_id=Iv1.client');
        $state = session('github.oauth_state');

        // Wrong state is rejected and nothing is linked.
        $this->get(route('github.callback', ['state' => 'forged', 'code' => 'abc']))->assertRedirect(route('settings.github'));
        $this->assertNull($user->githubAccount()->first());

        Http::fake([
            'github.com/login/oauth/access_token' => Http::response(['access_token' => 'ghu_user_token']),
            'api.github.com/user' => Http::response(['id' => 3003, 'login' => 'octo-mentee']),
        ]);

        $this->get(route('github.connect'));
        $this->get(route('github.callback', ['state' => session('github.oauth_state'), 'code' => 'abc']))->assertRedirect(route('settings.github'));

        $account = $user->githubAccount()->sole();
        $this->assertSame([3003, 'octo-mentee'], [$account->github_id, $account->login]);
        $this->assertStringNotContainsString('ghu_user_token', json_encode($account->getAttributes()));
        $this->assertNotSame($state, session('github.oauth_state')); // state is single use

        // The same GitHub account cannot be claimed by someone else.
        $other = User::factory()->mentee()->create();
        $this->actingAs($other)->get(route('github.connect'));
        $this->get(route('github.callback', ['state' => session('github.oauth_state'), 'code' => 'abc']));
        $this->assertNull($other->githubAccount()->first());

        Livewire::actingAs($user)->test(GitHubSettings::class)->assertSee('octo-mentee')->call('unlink');
        $this->assertNull($user->githubAccount()->first());
    }

    public function test_account_linking_unavailable_when_disabled(): void
    {
        $this->enable(enabled: false);
        $user = User::factory()->mentee()->create();

        $this->actingAs($user)->get(route('github.connect'))->assertNotFound();
        $this->actingAs($user)->get(route('settings.github'))->assertOk()->assertSee('not enabled');
        $this->actingAs($user)->get(route('settings.profile'))->assertDontSee(route('settings.github'));
    }

    public function test_project_and_individual_statistics(): void
    {
        $this->enable();
        [$project, $repository, $mentee] = $this->linkedProject();
        $outsider = Project::factory()->withLead()->create();
        $outsideRepo = $outsider->repositories()->create(['provider' => 'github', 'full_name' => 'Other/Repo']);

        $make = fn (Repository $repo, string $type, string $id, ?int $actor, string $login) => GitHubActivity::create([
            'repository_id' => $repo->id, 'type' => $type, 'external_id' => $id, 'actor_github_id' => $actor,
            'actor_login' => $login, 'title' => "Item {$id}", 'occurred_at' => now(),
        ]);
        $make($repository, 'commit', 'c1', 1001, 'mentee-gh');
        $make($repository, 'commit', 'c2', 1001, 'mentee-gh');
        $make($repository, 'pull_request', 'p1', 1001, 'mentee-gh');
        $make($repository, 'commit', 'c3', 4004, 'stranger');
        $make($outsideRepo, 'commit', 'c4', 1001, 'mentee-gh'); // not a member there: excluded from individual stats

        Livewire::actingAs($mentee)->test(Activity::class, ['project' => $project])
            ->assertViewHas('totals', fn ($t) => $t['commit'] === 3 && $t['pull_request'] === 1)
            ->assertViewHas('contributors', fn ($c) => $c->first()['user']?->is($mentee) && $c->first()['total'] === 3 && $c->count() === 2)
            ->assertSee('@stranger');

        Livewire::actingAs(User::factory()->mentee()->create())->test(Activity::class, ['project' => $project])->assertForbidden();

        $this->actingAs($mentee)->get(route('projects.show', ['project' => $project, 'tab' => 'activity']))->assertOk()->assertSee('Activity indicators');

        Livewire::actingAs($mentee)->test(ProgressCard::class)
            ->assertViewHas('github', fn ($g) => $g['counts']['commit'] === 2 && $g['total'] === 3 && $g['projects']->count() === 1)
            ->assertSee('GitHub activity');
    }

    public function test_super_admin_sees_sync_history_and_can_reconcile(): void
    {
        Queue::fake();
        $this->enable();
        [, $repository] = $this->linkedProject();
        GitHubSyncRun::create(['repository_id' => $repository->id, 'repository_name' => 'FreeDev/Hub', 'trigger' => 'scheduled', 'status' => SyncStatus::Failed, 'error' => 'GitHub API error (HTTP 502).', 'started_at' => now()]);

        $root = User::factory()->superAdmin()->create();
        session()->put('auth.password_confirmed_at', time());

        Livewire::actingAs($root)->test(Integrations::class)
            ->assertSee('GitHub API error (HTTP 502).')
            ->assertSee(route('github.webhook'))
            ->call('syncGitHub');

        Queue::assertPushed(SyncGitHubRepository::class);
    }
}
