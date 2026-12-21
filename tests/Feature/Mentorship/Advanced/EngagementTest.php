<?php

namespace Tests\Feature\Mentorship\Advanced;

use App\Actions\Engagement\HandleEngagementAlert;
use App\Actions\Engagement\MonitorEngagement;
use App\Enums\AlertState;
use App\Enums\EngagementStatus;
use App\Enums\NotificationType;
use App\Enums\WorkStatus;
use App\Livewire\Engagement\Index;
use App\Models\EngagementAlert;
use App\Models\GitHubAccount;
use App\Models\TrainingAssignment;
use App\Models\User;
use App\Services\Mentorship\EngagementMonitor;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\TestCase;

class EngagementTest extends TestCase
{
    use MentorshipTestHelpers, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpMentorship();
    }

    private function engagementOf(?User $mentee = null): ?EngagementStatus
    {
        $mentee = ($mentee ?? $this->mentee)->fresh();

        return app(EngagementMonitor::class)->assess(collect([$mentee]))[$mentee->id]['status'];
    }

    private function triggered(): array
    {
        $result = app(EngagementMonitor::class)->assess(collect([$this->mentee->fresh()]))[$this->mentee->id];

        return collect($result['indicators'])->where('triggered', true)->pluck('key')->all();
    }

    public function test_recently_activated_mentee_is_active(): void
    {
        $this->assertSame(EngagementStatus::Active, $this->engagementOf());
        $this->assertSame([], $this->triggered());
    }

    public function test_indicators_are_explainable_and_escalate(): void
    {
        TrainingAssignment::factory()->create(['mentee_id' => $this->mentee->id, 'status' => WorkStatus::InProgress, 'due_on' => today()->subDays(3)]);
        $this->assertSame(EngagementStatus::NeedsAttention, $this->engagementOf());
        $this->assertSame(['overdue'], $this->triggered());

        $this->mentee->forceFill(['activated_at' => now()->subDays(10)])->save();
        TrainingAssignment::factory()->create(['mentee_id' => $this->mentee->id, 'status' => WorkStatus::Assigned, 'due_on' => today()->addWeek(), 'created_at' => now()->subDays(20)]);
        $this->assertContains('last_activity', $this->triggered());
        $this->assertContains('pending_training', $this->triggered());
        $this->assertSame(EngagementStatus::FollowUpRequired, $this->engagementOf());

        $this->mentee->forceFill(['activated_at' => now()->subDays(30)])->save();
        $this->assertSame(EngagementStatus::Inactive, $this->engagementOf());
    }

    public function test_github_activity_is_never_an_input(): void
    {
        // Mid-week, so activation two days earlier falls in the current week and no weekly report is expected
        // yet (on a Sunday or Monday it would fall in last week and trigger "missing weekly reports").
        $this->travelTo(now()->next('Wednesday')->setTime(10, 0));
        $this->mentee->forceFill(['activated_at' => now()->subDays(2)])->save();
        GitHubAccount::create(['user_id' => $this->mentee->id, 'github_id' => 7, 'login' => 'mia', 'verified_at' => now()->subYear()]);

        $this->assertSame(EngagementStatus::Active, $this->engagementOf(), 'no GitHub activity does not lower engagement');
        $keys = collect(app(EngagementMonitor::class)->assess(collect([$this->mentee->fresh()]))[$this->mentee->id]['indicators'])->pluck('key');
        $this->assertFalse($keys->contains(fn ($k) => str_contains($k, 'github')));
    }

    public function test_platform_activity_resets_the_quiet_period(): void
    {
        $this->mentee->forceFill(['activated_at' => now()->subDays(40)])->save();
        $this->assertSame(EngagementStatus::Inactive, $this->engagementOf());

        TrainingAssignment::factory()->create(['mentee_id' => $this->mentee->id, 'status' => WorkStatus::InProgress, 'started_at' => now()->subDay(), 'due_on' => today()->addWeek()]);
        $this->assertNotSame(EngagementStatus::Inactive, $this->engagementOf());
    }

    public function test_alerts_are_deduplicated_escalated_and_auto_resolved(): void
    {
        $overdue = TrainingAssignment::factory()->create(['mentee_id' => $this->mentee->id, 'status' => WorkStatus::InProgress, 'due_on' => today()->subDays(3)]);
        $alerts = fn () => $this->mentor->notifications()->where('data->kind', NotificationType::EngagementAlert->value)->count();

        $this->assertSame(1, app(MonitorEngagement::class)->handle()['created']);
        app(MonitorEngagement::class)->handle();
        $this->assertSame(1, EngagementAlert::count());
        $this->assertSame(1, $alerts());
        $this->assertFalse($this->mentee->notifications()->where('data->kind', NotificationType::EngagementAlert->value)->exists(), 'mentees are not told');

        $this->mentee->forceFill(['activated_at' => now()->subDays(30)])->save();
        $this->assertSame(1, app(MonitorEngagement::class)->handle()['escalated']);
        $this->assertSame(EngagementStatus::Inactive, EngagementAlert::first()->status);
        $this->assertSame(2, $alerts());

        $this->mentee->forceFill(['activated_at' => now()])->save();
        $overdue->update(['status' => WorkStatus::Validated]);
        $this->assertSame(1, app(MonitorEngagement::class)->handle()['resolved']);
        $this->assertSame(AlertState::Resolved, EngagementAlert::first()->state);
        $this->assertNull(EngagementAlert::first()->open_mentee_id);
    }

    public function test_acknowledge_resolve_and_cooldown(): void
    {
        TrainingAssignment::factory()->create(['mentee_id' => $this->mentee->id, 'status' => WorkStatus::InProgress, 'due_on' => today()->subDays(3)]);
        app(MonitorEngagement::class)->handle();
        $alert = EngagementAlert::first();

        $this->assertFalse($this->mentee->can('handle', $alert));
        $this->assertFalse(User::factory()->mentor()->create()->can('handle', $alert));

        app(HandleEngagementAlert::class)->acknowledge($this->mentor, $alert);
        $this->assertSame(AlertState::Acknowledged, $alert->fresh()->state);
        app(HandleEngagementAlert::class)->resolve($this->mentor, $alert->fresh(), 'Talked during our call');
        $this->assertSame(AlertState::Resolved, $alert->fresh()->state);

        app(MonitorEngagement::class)->handle();
        $this->assertSame(1, EngagementAlert::count(), 'no new alert at the same level during the cooldown');

        $this->travel(8)->days();
        app(MonitorEngagement::class)->handle();
        $this->assertSame(2, EngagementAlert::count());
    }

    public function test_only_one_open_alert_per_mentee_at_database_level(): void
    {
        EngagementAlert::create(['mentee_id' => $this->mentee->id, 'open_mentee_id' => $this->mentee->id, 'status' => EngagementStatus::NeedsAttention, 'state' => AlertState::Open, 'indicators' => [], 'detected_at' => now(), 'evaluated_at' => now()]);

        $this->expectException(UniqueConstraintViolationException::class);
        DB::table('engagement_alerts')->insert(['mentee_id' => $this->mentee->id, 'open_mentee_id' => $this->mentee->id, 'status' => 'inactive', 'state' => 'open', 'indicators' => '[]', 'detected_at' => now(), 'evaluated_at' => now(), 'created_at' => now(), 'updated_at' => now()]);
    }

    public function test_engagement_page_scoping(): void
    {
        $other = User::factory()->mentee()->create(['name' => 'Otto Other']);
        $this->pair(User::factory()->mentor()->create(), $other);

        Livewire::actingAs($this->mentor)->test(Index::class)->assertSee('Mia Mentee')->assertDontSee('Otto Other');
        Livewire::actingAs($this->admin)->test(Index::class)->assertSee('Mia Mentee')->assertSee('Otto Other');
        $this->actingAs($this->mentee)->get(route('engagement.index'))->assertForbidden();
        $this->actingAs($this->mentor)->get(route('engagement.index', ['mentee' => $this->mentee->id]))->assertOk();
    }
}
