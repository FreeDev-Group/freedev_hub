<?php

namespace Tests\Feature\Mentorship\Advanced;

use App\Actions\Meetings\ScheduleMeeting;
use App\Enums\NotificationType;
use App\Enums\Permission;
use App\Enums\Role;
use App\Models\User;
use App\Support\QuickActions;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MentorshipDashboardTest extends TestCase
{
    use MentorshipTestHelpers, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpMentorship();
    }

    private function meeting(): void
    {
        app(ScheduleMeeting::class)->handle($this->mentor, null, [
            'type' => 'one_on_one', 'title' => 'Dashboard check-in',
            'starts_at' => $this->local('+1 day', '10:00'), 'ends_at' => $this->local('+1 day', '11:00'),
            'participant_ids' => [$this->mentee->id],
        ]);
    }

    public function test_dashboards_show_real_mentorship_data(): void
    {
        $this->meeting();

        $this->actingAs($this->admin)->get(route('dashboard'))->assertOk()
            ->assertSee(__('Onboarding in progress'))->assertSee(__('Mentee engagement'))->assertSee('Dashboard check-in');
        $this->actingAs($this->mentor)->get(route('dashboard'))->assertOk()
            ->assertSee(__('Mentees currently onboarding'))->assertSee('Mia Mentee')->assertSee('Dashboard check-in');
        $this->actingAs($this->mentee)->get(route('dashboard'))->assertOk()
            ->assertSee(__('My onboarding'))->assertSee(__('No active development plan'))->assertSee('Dashboard check-in');
    }

    public function test_empty_dashboards_render_empty_states(): void
    {
        $this->actingAs(User::factory()->mentor()->create())->get(route('dashboard'))->assertOk()
            ->assertSee(__('No upcoming meeting'))->assertSee(__('No onboarding in progress'));
    }

    public function test_dashboards_render_in_french(): void
    {
        $this->mentor->update(['locale' => 'fr']);
        $this->actingAs($this->mentor)->get(route('dashboard'))->assertOk()->assertSee('Réunions à venir');
    }

    public function test_quick_action_and_permissions(): void
    {
        $this->assertContains(__('Schedule meeting'), array_column(QuickActions::for($this->mentor), 'label'));
        $this->assertNotContains(__('Schedule meeting'), array_column(QuickActions::for($this->mentee), 'label'));
        $this->assertTrue($this->admin->can(Permission::MonitorMentorship->value));
        $this->assertFalse($this->mentor->can(Permission::MonitorMentorship->value));
        $this->assertFalse($this->mentor->can(Permission::ConfigureMentorship->value));
    }

    public function test_super_administrators_receive_no_mentorship_notifications(): void
    {
        $super = User::factory()->superAdmin()->create();
        $this->meeting();
        foreach (NotificationType::cases() as $type) {
            if (in_array($type->value, ['onboarding_progress', 'onboarding_completed', 'meeting_scheduled', 'engagement_alert', 'cohort_objective'], true)) {
                $this->assertNotContains($type, NotificationType::forRole(Role::SuperAdmin), "{$type->value} is not a technical notification");
            }
        }
        $this->assertSame([], $this->kinds($super));
    }

    public function test_notification_types_have_complete_metadata(): void
    {
        foreach (NotificationType::cases() as $type) {
            $this->assertNotSame('', $type->label());
            $this->assertNotSame('', $type->description());
        }
    }
}
