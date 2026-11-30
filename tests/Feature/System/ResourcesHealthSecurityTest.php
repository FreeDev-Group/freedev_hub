<?php

namespace Tests\Feature\System;

use App\Enums\Feature;
use App\Enums\HealthStatus;
use App\Livewire\Resources\Index as ResourceIndex;
use App\Livewire\Settings\TwoFactor;
use App\Livewire\System\General;
use App\Livewire\System\Health;
use App\Livewire\System\Resources;
use App\Models\Cohort;
use App\Models\Resource;
use App\Models\ResourceCategory;
use App\Models\User;
use App\Services\System\AuditLogger;
use App\Services\System\Features;
use App\Services\System\HealthMonitor;
use Database\Seeders\ResourceCategorySeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use PragmaRX\Google2FA\Google2FA;

class ResourcesHealthSecurityTest extends SystemTestCase
{
    private function saveResource(array $form, $file = null)
    {
        return Livewire::actingAs($this->root)->test(Resources::class)
            ->call('create')
            ->set('form', array_merge([
                'resource_category_id' => (string) ResourceCategory::first()->id, 'title' => 'Doc', 'description' => '', 'icon' => '',
                'url' => '', 'access_instructions' => '', 'status' => 'published', 'roles' => [], 'cohorts' => [],
            ], $form))
            ->set('file', $file)
            ->call('save');
    }

    public function test_resource_visibility_follows_status_roles_and_cohorts(): void
    {
        $this->seed(ResourceCategorySeeder::class);
        $this->assertSame(7, ResourceCategory::count());
        $cohort = Cohort::factory()->create();
        $inCohort = User::factory()->mentee()->create(['cohort_id' => $cohort->id]);
        $otherMentee = User::factory()->mentee()->create();
        $mentor = User::factory()->mentor()->create();

        $this->saveResource(['title' => 'Everyone guide', 'url' => 'https://example.com/a'])->assertHasNoErrors();
        $this->saveResource(['title' => 'Mentor handbook', 'url' => 'https://example.com/b', 'roles' => ['mentor']]);
        $this->saveResource(['title' => 'Cohort kit', 'url' => 'https://example.com/c', 'roles' => ['mentee'], 'cohorts' => [(string) $cohort->id]]);
        $this->saveResource(['title' => 'Draft idea', 'url' => 'https://example.com/d', 'status' => 'draft']);
        $this->saveResource(['title' => 'Old tool', 'url' => 'https://example.com/e', 'status' => 'archived']);

        $titles = fn (User $u) => Resource::visibleTo($u)->pluck('title')->sort()->values()->all();
        $this->assertSame(['Cohort kit', 'Everyone guide'], $titles($inCohort));
        $this->assertSame(['Everyone guide'], $titles($otherMentee));
        $this->assertSame(['Everyone guide', 'Mentor handbook'], $titles($mentor));

        Livewire::actingAs($otherMentee)->test(ResourceIndex::class)->assertSee('Everyone guide')->assertDontSee('Cohort kit')->assertDontSee('Draft idea');
    }

    public function test_resources_need_a_url_or_file_and_files_are_served_privately(): void
    {
        Storage::fake('local');
        $this->seed(ResourceCategorySeeder::class);

        $this->saveResource(['title' => 'Empty'])->assertHasErrors('url');
        $this->saveResource(['title' => 'Bad', 'url' => 'javascript:alert(1)'])->assertHasErrors('url');
        $this->saveResource(['title' => 'Bad icon', 'url' => 'https://example.com', 'icon' => 'does-not-exist'])->assertHasErrors('icon');
        $this->saveResource(['title' => 'Starter kit', 'roles' => ['mentor']], UploadedFile::fake()->create('kit.zip', 100, 'application/zip'))->assertHasNoErrors();

        $resource = Resource::where('title', 'Starter kit')->sole();
        Storage::disk('local')->assertExists($resource->file_path);

        $this->actingAs(User::factory()->mentor()->create())->get(route('resources.file', $resource))->assertOk()->assertDownload('kit.zip');
        $this->actingAs(User::factory()->mentee()->create())->get(route('resources.file', $resource))->assertForbidden();
    }

    public function test_resource_center_respects_feature_flag_and_management_permission(): void
    {
        $mentee = User::factory()->mentee()->create();
        $this->actingAs($mentee)->get(route('resources.index'))->assertOk();

        app(Features::class)->set(Feature::ResourceCenter, false, $this->root);
        $this->actingAs($mentee)->get(route('resources.index'))->assertNotFound();

        $this->actingAs(User::factory()->admin()->create())->withSession(['auth.password_confirmed_at' => time()])->get(route('system.resources'))->assertForbidden();
    }

    public function test_health_checks_report_real_or_unknown_states(): void
    {
        $results = app(HealthMonitor::class)->run();

        $this->assertSame(HealthStatus::Ok, $results['database']['status']);
        $this->assertSame(HealthStatus::Unknown, $results['scheduler']['status']);
        $this->assertSame(HealthStatus::Unknown, $results['backup']['status']);
        $this->assertSame(HealthStatus::Unknown, $results['integrations']['status']);

        $this->artisan('system:heartbeat')->assertSuccessful();
        $this->assertSame(HealthStatus::Ok, app(HealthMonitor::class)->run()['scheduler']['status']);

        $this->travel(10)->minutes();
        $this->assertSame(HealthStatus::Failing, app(HealthMonitor::class)->run()['scheduler']['status']);

        Livewire::actingAs($this->root)->test(Health::class)->call('run')->assertSee('Database');
    }

    public function test_backup_check_reads_the_status_file_written_by_the_backup_script(): void
    {
        $path = sys_get_temp_dir().'/freedev-backup-status-'.uniqid().'.json';
        config(['system.backup_status_path' => $path]);
        $backup = fn () => app(HealthMonitor::class)->run()['backup']['status'];

        try {
            $this->assertSame(HealthStatus::Unknown, $backup());

            file_put_contents($path, json_encode(['status' => 'ok', 'finished_at' => now()->subHour()->toIso8601String(), 'type' => 'daily']));
            $this->assertSame(HealthStatus::Ok, $backup());

            $this->travel(2)->days();
            $this->assertSame(HealthStatus::Warning, $backup());

            file_put_contents($path, json_encode(['status' => 'failed', 'finished_at' => now()->toIso8601String()]));
            $this->assertSame(HealthStatus::Failing, $backup());

            file_put_contents($path, 'not json');
            $this->assertSame(HealthStatus::Unknown, $backup());
        } finally {
            @unlink($path);
        }
    }

    public function test_error_summaries_and_audit_records_are_sanitized(): void
    {
        $message = HealthMonitor::sanitize('SQLSTATE[HY000] Access denied for user \'admin\'@\'db\' password=hunter22 at /var/www/app/Foo.php for ada@example.com {"exception":"..."}');

        $this->assertStringNotContainsString('hunter22', $message);
        $this->assertStringNotContainsString('ada@example.com', $message);
        $this->assertStringNotContainsString('/var/www', $message);

        $entry = app(AuditLogger::class)->record('test.action', null, ['mail.password' => 'x', 'nested' => ['client_secret' => 'y'], 'host' => 'smtp.example.com']);
        $this->assertEquals(['mail.password' => '[redacted]', 'nested' => ['client_secret' => '[redacted]'], 'host' => 'smtp.example.com'], $entry->properties);
    }

    public function test_maintenance_mode_blocks_everyone_but_super_admins(): void
    {
        Livewire::actingAs($this->root)->test(General::class)->set('maintenance_enabled', true)->set('maintenance_message', 'Back at noon')->call('save');

        $this->actingAs(User::factory()->mentee()->create())->get(route('dashboard'))->assertStatus(503)->assertSee('Back at noon');
        $this->actingAs($this->root)->get(route('system.dashboard'))->assertOk();
        auth()->logout();
        $this->get(route('login'))->assertOk();
    }

    public function test_two_factor_setup_flow_and_mandatory_for_super_admins(): void
    {
        $user = User::factory()->superAdmin(twoFactor: false)->create();

        $component = Livewire::actingAs($user)->test(TwoFactor::class)->call('enable');
        $secret = decrypt($user->fresh()->two_factor_secret);
        $component->set('code', '000000')->call('confirm')->assertHasErrors('code');
        $component->set('code', app(Google2FA::class)->getCurrentOtp($secret))->call('confirm')->assertHasNoErrors();

        $this->assertTrue($user->fresh()->hasConfirmedTwoFactor());
        Livewire::actingAs($user->fresh())->test(TwoFactor::class)->call('disable')->assertHasErrors('code');
        $this->assertTrue($user->fresh()->hasConfirmedTwoFactor());
    }
}
