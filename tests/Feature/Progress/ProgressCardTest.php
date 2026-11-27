<?php

namespace Tests\Feature\Progress;

use App\Enums\CompetencyLevel;
use App\Enums\EvaluationStatus;
use App\Enums\ProjectStatus;
use App\Enums\WorkStatus;
use App\Livewire\Progress\Show;
use App\Models\Mentorship;
use App\Models\Project;
use App\Models\ProjectEvaluation;
use App\Models\SkillAssessment;
use App\Models\Task;
use App\Models\TrainingAssignment;
use App\Models\User;
use App\Services\MenteeProgress;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class ProgressCardTest extends TestCase
{
    use RefreshDatabase;

    private User $mentee;

    private User $mentor;

    protected function setUp(): void
    {
        parent::setUp();
        $mentorship = Mentorship::factory()->create();
        $this->mentee = $mentorship->mentee;
        $this->mentor = $mentorship->mentor;
    }

    private function evaluation(Project $project, EvaluationStatus $status, ?string $score, ?string $publishedAt = null): ProjectEvaluation
    {
        return $project->evaluations()->create([
            'mentee_id' => $this->mentee->id, 'template_name' => 'Standard', 'status' => $status,
            'final_score' => $score, 'created_by' => $this->mentor->id,
            'published_by' => $publishedAt ? $this->mentor->id : null, 'published_at' => $publishedAt,
            'recommendations' => 'Document as you go',
        ]);
    }

    public function test_only_validated_work_and_published_evaluations_count(): void
    {
        $project = Project::factory()->withLead($this->mentor)->withMentees([$this->mentee])->create(['status' => ProjectStatus::Completed]);
        $other = Project::factory()->withLead($this->mentor)->withMentees([$this->mentee])->create(['status' => ProjectStatus::Completed]);

        Task::factory()->assignedTo($this->mentee)->create(['project_id' => $project->id, 'title' => 'Validated API', 'status' => WorkStatus::Validated, 'validated_at' => now(), 'validated_by' => $this->mentor->id]);
        Task::factory()->assignedTo($this->mentee)->create(['project_id' => $project->id, 'title' => 'Pending UI', 'status' => WorkStatus::PendingReview]);
        TrainingAssignment::factory()->create(['mentee_id' => $this->mentee->id, 'status' => WorkStatus::Validated, 'validated_at' => now(), 'validated_by' => $this->mentor->id]);
        TrainingAssignment::factory()->create(['mentee_id' => $this->mentee->id, 'status' => WorkStatus::InProgress]);

        $this->evaluation($project, EvaluationStatus::Published, '72.50', now()->subMonth()->toDateTimeString());
        $this->evaluation($other, EvaluationStatus::Draft, '99.00');

        Livewire::actingAs($this->mentee)->test(Show::class)
            ->assertOk()
            ->assertViewHas('tasks', fn ($tasks) => $tasks->pluck('title')->all() === ['Validated API'])
            ->assertViewHas('trainings', fn ($t) => $t->count() === 1)
            ->assertViewHas('evaluations', fn ($e) => $e->pluck('final_score')->all() === ['72.50'])
            ->assertViewHas('averageScore', 72.5)
            ->assertSee('Task validated: Validated API')
            ->assertDontSee('Pending UI')
            ->assertDontSee('99.00');
    }

    public function test_competencies_show_latest_explicit_assessment(): void
    {
        $first = SkillAssessment::factory()->create(['mentee_id' => $this->mentee->id, 'level' => CompetencyLevel::Beginner]);
        SkillAssessment::factory()->create(['mentee_id' => $this->mentee->id, 'skill_id' => $first->skill_id, 'level' => CompetencyLevel::Autonomous]);

        $current = app(MenteeProgress::class)->competencies($this->mentee);
        $this->assertCount(1, $current);
        $this->assertSame(CompetencyLevel::Autonomous, $current->first()->level);
    }

    public function test_access_is_limited_to_mentee_active_mentor_and_admin(): void
    {
        $this->actingAs($this->mentee)->get(route('progress.show'))->assertOk()->assertSee('My progress');
        $this->actingAs($this->mentor)->get(route('progress.show', $this->mentee))->assertOk();
        $this->actingAs(User::factory()->admin()->create())->get(route('progress.show', $this->mentee))->assertOk();

        $this->actingAs(User::factory()->mentor()->create())->get(route('progress.show', $this->mentee))->assertForbidden();
        $this->actingAs(User::factory()->mentee()->create())->get(route('progress.show', $this->mentee))->assertForbidden();
        $this->actingAs($this->mentor)->get(route('progress.show'))->assertNotFound();
    }

    public function test_summaries_aggregate_progression_per_mentee(): void
    {
        $project = Project::factory()->withLead($this->mentor)->withMentees([$this->mentee])->create();
        Task::factory()->assignedTo($this->mentee)->create(['project_id' => $project->id, 'status' => WorkStatus::Validated, 'validated_at' => now()]);
        Task::factory()->assignedTo($this->mentee)->create(['project_id' => $project->id, 'status' => WorkStatus::InProgress, 'due_on' => now()->subDay(), 'blocked_at' => now()]);
        TrainingAssignment::factory()->count(2)->create(['mentee_id' => $this->mentee->id]);

        $summary = app(MenteeProgress::class)->summaries(collect([$this->mentee->id]))[$this->mentee->id];

        $this->assertSame(['tasks' => 1, 'overdue' => 1, 'blocked' => 1, 'trainings' => 0, 'trainings_total' => 2, 'latest_score' => null], $summary);
    }

    public function test_active_mentor_opens_published_evaluations_from_the_card(): void
    {
        // The active mentor does not lead this project.
        $project = Project::factory()->withLead()->withMentees([$this->mentee])->create(['status' => ProjectStatus::Completed]);
        $evaluation = $this->evaluation($project, EvaluationStatus::Draft, null);

        $this->actingAs($this->mentor)->get(route('evaluations.show', $evaluation))->assertForbidden();

        $evaluation->update(['status' => EvaluationStatus::Published, 'final_score' => 64, 'published_at' => now(), 'published_by' => $project->leads()->value('users.id')]);

        $this->actingAs($this->mentor)->get(route('evaluations.show', $evaluation))->assertOk()->assertSee(route('progress.show', $this->mentee));
        $this->actingAs($this->mentor)->get(route('progress.show', $this->mentee))->assertSee(route('evaluations.show', $evaluation));
        $this->actingAs(User::factory()->mentor()->create())->get(route('evaluations.show', $evaluation))->assertForbidden();
    }

    public function test_admin_breadcrumb_points_to_mentorships(): void
    {
        $this->actingAs(User::factory()->admin()->create())->get(route('progress.show', $this->mentee))
            ->assertOk()
            ->assertSee(route('admin.mentorships.index'))
            ->assertDontSee('href="'.route('mentees.index').'"', false);
    }
}
