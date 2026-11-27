<?php

namespace Tests\Feature;

use App\Models\DevelopmentGoal;
use App\Models\Mentorship;
use App\Models\User;
use App\Models\WeeklyReport;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DashboardTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_sees_platform_overview_with_real_counts(): void
    {
        $admin = User::factory()->admin()->create();
        User::factory()->mentor()->count(2)->create();
        User::factory()->mentee()->count(3)->create(['name' => 'Listed Mentee']);

        $this->actingAs($admin)->get(route('dashboard'))
            ->assertOk()
            ->assertSee(__('Overview'))
            ->assertViewHas('stats', fn (array $stats) => $stats['users'] === 6 && $stats['mentors'] === 2 && $stats['mentees'] === 3)
            ->assertSee('Listed Mentee');
    }

    public function test_mentor_sees_mentor_dashboard(): void
    {
        $this->actingAs(User::factory()->mentor()->create())->get(route('dashboard'))
            ->assertOk()
            ->assertSee(__('Weekly reports awaiting feedback'))
            ->assertDontSee(__('Recently added users'));
    }

    public function test_mentee_sees_mentee_dashboard(): void
    {
        $this->actingAs(User::factory()->mentee()->create())->get(route('dashboard'))
            ->assertOk()
            ->assertSee(__('Current assignments'))
            ->assertDontSee(__('Weekly reports awaiting feedback'));
    }

    public function test_mentor_dashboard_lists_own_mentees_and_pending_reports(): void
    {
        $mentorship = Mentorship::factory()->create();
        $other = Mentorship::factory()->create();
        WeeklyReport::factory()->create(['mentee_id' => $mentorship->mentee_id]);

        $this->actingAs($mentorship->mentor)->get(route('dashboard'))
            ->assertSee($mentorship->mentee->name)
            ->assertDontSee($other->mentee->name)
            ->assertViewHas('pendingReports', fn ($reports) => $reports->count() === 1);
    }

    public function test_mentee_dashboard_shows_mentor_and_open_goals(): void
    {
        $mentorship = Mentorship::factory()->create();
        DevelopmentGoal::factory()->create(['mentee_id' => $mentorship->mentee_id, 'title' => 'Open goal']);
        DevelopmentGoal::factory()->create(['mentee_id' => $mentorship->mentee_id, 'title' => 'Done goal', 'status' => 'achieved']);

        $this->actingAs($mentorship->mentee)->get(route('dashboard'))
            ->assertSee($mentorship->mentor->name)
            ->assertSee('Open goal')
            ->assertDontSee('Done goal');
    }

    public function test_user_without_role_sees_guidance(): void
    {
        $this->actingAs(User::factory()->create())->get(route('dashboard'))
            ->assertOk()
            ->assertSee(__('Your account has no role yet'));
    }
}
