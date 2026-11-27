<?php

namespace Tests\Feature\Progress;

use App\Enums\EvaluationStatus;
use App\Enums\ProjectStatus;
use App\Enums\WorkStatus;
use App\Models\Cohort;
use App\Models\Mentorship;
use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use App\Services\PlatformAnalytics;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DashboardAnalyticsTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_analytics_use_published_evaluations_only(): void
    {
        $cohort = Cohort::factory()->create(['status' => 'active']);
        $mentorship = Mentorship::factory()->create();
        $mentee = $mentorship->mentee;
        $mentee->update(['cohort_id' => $cohort->id]);
        User::factory()->mentee()->create(); // unassigned

        $project = Project::factory()->withLead($mentorship->mentor)->withMentees([$mentee])->create(['status' => ProjectStatus::Completed]);
        $project->evaluations()->create(['mentee_id' => $mentee->id, 'template_name' => 'T', 'status' => EvaluationStatus::Draft, 'final_score' => 40, 'created_by' => $mentorship->mentor_id]);

        $analytics = app(PlatformAnalytics::class);
        $stats = $analytics->mentorship();
        $this->assertSame(2, $stats['mentees']);
        $this->assertSame(1, $stats['unassigned']);
        $this->assertSame(1, $stats['pending_evaluations']);
        $this->assertNull($analytics->cohorts()->first()['average_score']);
        $this->assertSame(0, $analytics->performanceChart()['total']);

        $project->evaluations()->update(['status' => EvaluationStatus::Published, 'final_score' => 80, 'published_at' => now(), 'published_by' => $mentorship->mentor_id]);

        $this->assertSame(0, $analytics->mentorship()['pending_evaluations']);
        $this->assertSame(80.0, $analytics->cohorts()->first()['average_score']);
        $this->assertSame(80.0, last($analytics->performanceChart()['datasets'][0]['data']));
        $this->assertSame(1, $analytics->projectStatuses()['completed']);

        $this->actingAs(User::factory()->admin()->create())->get(route('dashboard'))
            ->assertOk()->assertSee('Cohort progression')->assertSee('Skills distribution')->assertSee($cohort->name);
    }

    public function test_mentor_dashboard_shows_progression_and_blockers(): void
    {
        $mentorship = Mentorship::factory()->create();
        $project = Project::factory()->withLead($mentorship->mentor)->withMentees([$mentorship->mentee])->create();
        Task::factory()->assignedTo($mentorship->mentee)->create(['project_id' => $project->id, 'title' => 'Stuck deployment', 'status' => WorkStatus::InProgress, 'blocked_at' => now(), 'blocked_reason' => 'No access']);

        $this->actingAs($mentorship->mentor)->get(route('dashboard'))
            ->assertOk()
            ->assertSee('Overdue tasks and blockers')
            ->assertSee('Stuck deployment')
            ->assertSee(route('progress.show', $mentorship->mentee));
    }

    public function test_mentee_dashboard_shows_learning_progress_and_achievements(): void
    {
        $mentorship = Mentorship::factory()->create();
        $project = Project::factory()->withLead($mentorship->mentor)->withMentees([$mentorship->mentee])->create();
        Task::factory()->assignedTo($mentorship->mentee)->create(['project_id' => $project->id, 'title' => 'Login page', 'status' => WorkStatus::Validated, 'validated_at' => now()]);

        $this->actingAs($mentorship->mentee)->get(route('dashboard'))
            ->assertOk()
            ->assertSee('Learning progress')
            ->assertSee('Task validated: Login page');
    }

    public function test_mentor_progression_matches_listed_mentees(): void
    {
        $mentor = User::factory()->mentor()->create();
        foreach (range(1, 8) as $n) {
            Mentorship::factory()->create(['mentor_id' => $mentor->id, 'mentee_id' => User::factory()->mentee()->create(['name' => "Zed {$n}"])->id]);
        }
        // Created last (highest id) but listed first by name.
        $first = User::factory()->mentee()->create(['name' => 'Aaron First']);
        Mentorship::factory()->create(['mentor_id' => $mentor->id, 'mentee_id' => $first->id]);
        $project = Project::factory()->withLead($mentor)->withMentees([$first])->create();
        Task::factory()->assignedTo($first)->count(3)->create(['project_id' => $project->id, 'status' => WorkStatus::Validated, 'validated_at' => now()]);

        $this->actingAs($mentor)->get(route('dashboard'))
            ->assertOk()
            ->assertViewHas('progression', fn ($p) => ($p[$first->id]['tasks'] ?? null) === 3)
            ->assertSee('3 validated tasks');
    }

    public function test_admin_dashboard_keeps_user_statistics(): void
    {
        User::factory()->mentee()->create(['is_active' => false]);

        $this->actingAs(User::factory()->admin()->create())->get(route('dashboard'))
            ->assertOk()->assertSee('2 accounts · 1 deactivated');
    }
}
