<?php

namespace Tests\Feature\Reviews;

use App\Enums\ReviewDecision;
use App\Enums\SubmissionStatus;
use App\Enums\WorkStatus;
use App\Livewire\Projects\TaskPanel;
use App\Livewire\Reviews\Index;
use App\Livewire\Reviews\Show;
use App\Livewire\Reviews\SubmitWorkModal;
use App\Livewire\Trainings\Index as TrainingIndex;
use App\Models\Mentorship;
use App\Models\Project;
use App\Models\Review;
use App\Models\Submission;
use App\Models\Task;
use App\Models\TrainingAssignment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class ReviewWorkflowTest extends TestCase
{
    use RefreshDatabase;

    private Project $project;

    private User $lead;

    private User $mentee;

    private Task $task;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->mentee = User::factory()->mentee()->create();
        $this->project = Project::factory()->withLead()->withMentees([$this->mentee])->create();
        $this->lead = $this->project->leads()->first();
        $this->task = Task::factory()->status(WorkStatus::InProgress)->assignedTo($this->mentee)->create(['project_id' => $this->project->id]);
    }

    private function submitTask(User $user, array $links = ['https://github.com/freedev/hub/pull/1'], array $files = [])
    {
        return Livewire::actingAs($user)->test(SubmitWorkModal::class)
            ->call('open', 'task', $this->task->id)
            ->set('note', 'Done')
            ->set('links', $links)
            ->set('files', $files)
            ->call('submit');
    }

    private function decide(User $user, Submission $submission, string $method, string $feedback = '')
    {
        return Livewire::actingAs($user)->test(Show::class, ['submission' => $submission])
            ->set('feedback', $feedback)
            ->call($method);
    }

    public function test_assignee_submits_work_with_evidence(): void
    {
        $this->submitTask($this->mentee, ['https://github.com/freedev/hub/pull/1'], [UploadedFile::fake()->create('report.pdf', 50, 'application/pdf')])
            ->assertHasNoErrors()
            ->assertDispatched('work-submitted');

        $submission = Submission::with('evidences')->firstOrFail();
        $this->assertSame(WorkStatus::PendingReview, $this->task->fresh()->status);
        $this->assertSame(SubmissionStatus::Pending, $submission->status);
        $this->assertSame($this->mentee->id, $submission->submitted_by);
        $this->assertEqualsCanonicalizing(['link', 'file'], $submission->evidences->pluck('type')->all());
        Storage::disk('local')->assertExists($submission->evidences->firstWhere('type', 'file')->path);
    }

    public function test_submission_requires_valid_evidence_and_work_in_progress(): void
    {
        $this->submitTask($this->mentee, [''])->assertHasErrors('evidence');
        $this->submitTask($this->mentee, ['javascript:alert(1)'])->assertHasErrors('links.0');
        $this->submitTask($this->mentee, [], [UploadedFile::fake()->create('virus.exe', 10)])->assertHasErrors('files.0');

        $this->task->update(['status' => WorkStatus::Assigned]);
        $this->submitTask($this->mentee)->assertHasErrors('evidence');

        $this->assertSame(0, Submission::count());
    }

    public function test_only_assignees_can_submit_and_not_twice(): void
    {
        Livewire::actingAs($this->lead)->test(SubmitWorkModal::class)->call('open', 'task', $this->task->id)->assertForbidden();

        $this->submitTask($this->mentee)->assertHasNoErrors();
        $this->submitTask($this->mentee)->assertHasErrors('evidence');
        $this->assertSame(1, Submission::count());
    }

    public function test_lead_approves_and_decision_is_traceable_and_idempotent(): void
    {
        $this->submitTask($this->mentee);
        $submission = Submission::firstOrFail();

        $this->decide($this->lead, $submission, 'approve', 'Great work')->assertHasNoErrors()->assertRedirect(route('reviews.index'));
        $this->decide($this->lead, $submission, 'approve')->assertHasNoErrors();

        $task = $this->task->fresh();
        $this->assertSame(WorkStatus::Validated, $task->status);
        $this->assertSame($this->lead->id, $task->validated_by);
        $this->assertNotNull($task->validated_at);

        $this->assertSame(1, Review::count());
        $review = Review::first();
        $this->assertSame(ReviewDecision::Approved, $review->decision);
        $this->assertSame($this->lead->id, $review->reviewer_id);
        $this->assertNotNull($review->reviewed_at);
        $this->assertSame(SubmissionStatus::Approved, $submission->fresh()->status);

        $this->decide($this->lead, $submission, 'requestChanges', 'Actually no')->assertHasErrors('decision');
        $this->assertSame(ReviewDecision::Approved, $review->fresh()->decision);
    }

    public function test_changes_require_feedback_and_cycle_back_to_in_progress(): void
    {
        $this->submitTask($this->mentee);
        $first = Submission::firstOrFail();

        $this->decide($this->lead, $first, 'requestChanges')->assertHasErrors('feedback');
        $this->decide($this->lead, $first, 'requestChanges', 'Add tests for the edge cases.')->assertHasNoErrors();
        $this->assertSame(WorkStatus::ChangesRequested, $this->task->fresh()->status);

        // Mentee sees feedback and resumes.
        Livewire::actingAs($this->mentee)->test(TaskPanel::class, ['project' => $this->project])
            ->call('open', $this->task->id)
            ->assertSee('Add tests for the edge cases.')
            ->call('resume');
        $this->assertSame(WorkStatus::InProgress, $this->task->fresh()->status);

        $this->submitTask($this->mentee)->assertHasNoErrors();
        $this->assertSame(2, $this->task->submissions()->count());
        $this->assertSame(SubmissionStatus::ChangesRequested, $first->fresh()->status);

        // The superseded submission cannot be reviewed anymore.
        $this->decide($this->lead, $first, 'approve')->assertHasErrors('decision');
        $this->assertSame(WorkStatus::PendingReview, $this->task->fresh()->status);
    }

    public function test_mentees_admins_and_other_mentors_cannot_review(): void
    {
        $teammate = User::factory()->mentee()->create();
        $this->project->memberships()->create(['user_id' => $teammate->id, 'role' => 'member']);
        $this->submitTask($this->mentee);
        $submission = Submission::firstOrFail();

        foreach ([$this->mentee, $teammate, User::factory()->admin()->create()] as $user) {
            $this->decide($user, $submission, 'approve')->assertForbidden();
        }

        $this->actingAs(User::factory()->mentor()->create())->get(route('reviews.show', $submission))->assertForbidden();

        $this->assertSame(WorkStatus::PendingReview, $this->task->fresh()->status);
        $this->assertSame(0, Review::count());
    }

    public function test_training_is_submitted_by_mentee_and_reviewed_by_active_mentor(): void
    {
        $mentorship = Mentorship::factory()->create();
        $assignment = TrainingAssignment::factory()->create(['mentee_id' => $mentorship->mentee_id, 'status' => WorkStatus::InProgress]);

        Livewire::actingAs($mentorship->mentee)->test(SubmitWorkModal::class)
            ->call('open', 'training_assignment', $assignment->id)
            ->set('links', ['https://example.com/certificate'])
            ->call('submit')
            ->assertHasNoErrors();

        $submission = $assignment->submissions()->firstOrFail();

        Livewire::actingAs(User::factory()->mentor()->create())->test(Show::class, ['submission' => $submission])->assertForbidden();
        $this->decide($mentorship->mentor, $submission, 'approve')->assertHasNoErrors();

        $this->assertSame(WorkStatus::Validated, $assignment->fresh()->status);

        Livewire::actingAs($mentorship->mentee)->test(TrainingIndex::class)->assertSee(WorkStatus::Validated->label());
    }

    public function test_former_mentor_cannot_validate_training(): void
    {
        $mentorship = Mentorship::factory()->create();
        $assignment = TrainingAssignment::factory()->create(['mentee_id' => $mentorship->mentee_id, 'status' => WorkStatus::InProgress]);
        Livewire::actingAs($mentorship->mentee)->test(SubmitWorkModal::class)
            ->call('open', 'training_assignment', $assignment->id)->set('links', ['https://example.com/c'])->call('submit');
        $mentorship->update(['ended_at' => now()]);

        Livewire::actingAs($mentorship->mentor)->test(Show::class, ['submission' => $assignment->submissions()->first()])->assertForbidden();
        $this->assertSame(WorkStatus::PendingReview, $assignment->fresh()->status);
    }

    public function test_review_center_lists_only_reviewable_pending_work(): void
    {
        $this->submitTask($this->mentee);
        $otherProject = Project::factory()->withLead()->withMentees()->create();
        $otherTask = Task::factory()->status(WorkStatus::PendingReview)->create(['project_id' => $otherProject->id, 'title' => 'Not mine']);
        $otherTask->submissions()->create(['submitted_by' => $otherProject->mentees()->first()->id, 'status' => 'pending', 'submitted_at' => now()]);

        Livewire::actingAs($this->lead)->test(Index::class)
            ->assertSee($this->task->title)
            ->assertDontSee('Not mine');

        $this->actingAs($this->mentee)->get(route('reviews.index'))->assertForbidden();
    }

    public function test_evidence_files_are_private(): void
    {
        $this->submitTask($this->mentee, [], [UploadedFile::fake()->create('report.pdf', 50, 'application/pdf')]);
        $evidence = Submission::firstOrFail()->evidences()->firstOrFail();

        $this->actingAs($this->lead)->get(route('evidence.show', $evidence))->assertOk()->assertDownload('report.pdf');
        $this->actingAs($this->mentee)->get(route('evidence.show', $evidence))->assertOk();
        $this->actingAs(User::factory()->mentee()->create())->get(route('evidence.show', $evidence))->assertForbidden();
    }

    public function test_mentor_dashboard_shows_pending_reviews(): void
    {
        $this->submitTask($this->mentee);

        $this->actingAs($this->lead)->get(route('dashboard'))
            ->assertSee(__('Pending reviews'))
            ->assertSee($this->task->title);
    }
}
