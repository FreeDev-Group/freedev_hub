<?php

namespace Tests\Feature\Projects;

use App\Enums\WorkStatus;
use App\Livewire\Projects\Milestones;
use App\Livewire\Projects\Show;
use App\Livewire\Projects\TaskPanel;
use App\Models\Milestone;
use App\Models\Project;
use App\Models\Skill;
use App\Models\Task;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class TaskManagementTest extends TestCase
{
    use RefreshDatabase;

    private Project $project;

    private User $lead;

    private User $mentee;

    protected function setUp(): void
    {
        parent::setUp();
        $this->mentee = User::factory()->mentee()->create();
        $this->project = Project::factory()->withLead()->withMentees([$this->mentee])->create();
        $this->lead = $this->project->leads()->first();
    }

    private function panel(User $user)
    {
        return Livewire::actingAs($user)->test(TaskPanel::class, ['project' => $this->project]);
    }

    public function test_lead_creates_task_with_assignees_skills_and_milestone(): void
    {
        $skill = Skill::factory()->create();
        $milestone = Milestone::factory()->create(['project_id' => $this->project->id]);

        $this->panel($this->lead)
            ->call('create')
            ->set('title', 'Build the events page')
            ->set('priority', 'high')
            ->set('milestone_id', (string) $milestone->id)
            ->set('assignee_ids', [(string) $this->mentee->id])
            ->set('skill_ids', [(string) $skill->id])
            ->call('save')
            ->assertHasNoErrors()
            ->assertDispatched('task-saved');

        $task = Task::firstOrFail();
        $this->assertSame(WorkStatus::Assigned, $task->status);
        $this->assertSame([$this->mentee->id], $task->assignees->pluck('id')->all());
        $this->assertSame([$skill->id], $task->skills->pluck('id')->all());
        $this->assertSame($milestone->id, $task->milestone_id);
    }

    public function test_task_references_must_belong_to_the_project(): void
    {
        $outsider = User::factory()->mentee()->create();
        $foreignMilestone = Milestone::factory()->create();

        $this->panel($this->lead)
            ->call('create')
            ->set('title', 'Task')
            ->set('assignee_ids', [(string) $outsider->id, (string) $this->lead->id])
            ->set('milestone_id', (string) $foreignMilestone->id)
            ->call('save')
            ->assertHasErrors(['assignee_ids.0', 'assignee_ids.1', 'milestone_id']);

        $this->assertSame(0, Task::count());
    }

    public function test_mentees_cannot_create_or_edit_tasks(): void
    {
        $task = Task::factory()->assignedTo($this->mentee)->create(['project_id' => $this->project->id]);

        $this->panel($this->mentee)->call('create')->assertForbidden();
        $this->panel($this->mentee)->call('open', $task->id)->call('edit')->assertForbidden();
        $this->panel($this->mentee)->call('open', $task->id)->call('delete')->assertForbidden();
    }

    public function test_assignee_moves_task_on_the_board_and_positions_are_reordered(): void
    {
        $a = Task::factory()->status(WorkStatus::InProgress)->create(['project_id' => $this->project->id, 'position' => 1]);
        $b = Task::factory()->status(WorkStatus::InProgress)->create(['project_id' => $this->project->id, 'position' => 2]);
        $task = Task::factory()->assignedTo($this->mentee)->create(['project_id' => $this->project->id]);

        Livewire::actingAs($this->mentee)->test(Show::class, ['project' => $this->project])
            ->call('moveTask', $task->id, 1, 'in_progress')
            ->assertHasNoErrors();

        $this->assertSame(WorkStatus::InProgress, $task->fresh()->status);
        $this->assertNotNull($task->fresh()->started_at);
        $this->assertSame(
            [$a->id, $task->id, $b->id],
            Task::where('status', WorkStatus::InProgress)->orderBy('position')->pluck('id')->all(),
        );
    }

    public function test_review_states_cannot_be_reached_from_the_board(): void
    {
        $task = Task::factory()->assignedTo($this->mentee)->create(['project_id' => $this->project->id]);
        $pending = Task::factory()->status(WorkStatus::PendingReview)->assignedTo($this->mentee)->create(['project_id' => $this->project->id]);

        $component = Livewire::actingAs($this->lead)->test(Show::class, ['project' => $this->project]);
        $component->call('moveTask', $task->id, 0, 'validated')->assertHasErrors('task');
        $component->call('moveTask', $pending->id, 0, 'assigned')->assertHasErrors('task');

        $this->assertSame(WorkStatus::Assigned, $task->fresh()->status);
        $this->assertSame(WorkStatus::PendingReview, $pending->fresh()->status);
    }

    public function test_unknown_board_status_is_rejected_without_server_error(): void
    {
        $task = Task::factory()->assignedTo($this->mentee)->create(['project_id' => $this->project->id]);

        Livewire::actingAs($this->mentee)->test(Show::class, ['project' => $this->project])
            ->call('moveTask', $task->id, 0, 'not-a-status')
            ->assertStatus(422);

        $this->assertSame(WorkStatus::Assigned, $task->fresh()->status);
    }

    public function test_non_assignee_mentee_cannot_move_task(): void
    {
        $teammate = User::factory()->mentee()->create();
        $this->project->memberships()->create(['user_id' => $teammate->id, 'role' => 'member']);
        $task = Task::factory()->assignedTo($this->mentee)->create(['project_id' => $this->project->id]);

        Livewire::actingAs($teammate)->test(Show::class, ['project' => $this->project])
            ->call('moveTask', $task->id, 0, 'in_progress')
            ->assertForbidden();
    }

    public function test_assignee_reports_and_resolves_blocker(): void
    {
        $task = Task::factory()->assignedTo($this->mentee)->create(['project_id' => $this->project->id]);

        $this->panel($this->mentee)->call('open', $task->id)
            ->call('saveBlocker')->assertHasErrors('blocked_reason')
            ->set('blocked_reason', 'Missing API credentials')->call('saveBlocker')->assertHasNoErrors();
        $this->assertTrue($task->fresh()->isBlocked());

        $this->panel($this->mentee)->call('open', $task->id)->call('clearBlocker');
        $this->assertFalse($task->fresh()->isBlocked());
    }

    public function test_members_comment_admins_read_only(): void
    {
        $task = Task::factory()->create(['project_id' => $this->project->id]);

        $this->panel($this->mentee)->call('open', $task->id)
            ->call('addComment')->assertHasErrors('body')
            ->set('comment', 'I can take this one.')->call('addComment')->assertHasNoErrors();
        $this->assertSame(1, $task->comments()->count());

        $this->panel(User::factory()->admin()->create())->call('open', $task->id)
            ->set('comment', 'Hello')->call('addComment')->assertForbidden();
    }

    public function test_attachments_are_private_and_authorized(): void
    {
        Storage::fake('local');
        $task = Task::factory()->assignedTo($this->mentee)->create(['project_id' => $this->project->id]);

        $this->panel($this->mentee)->call('open', $task->id)
            ->set('upload', UploadedFile::fake()->create('notes.exe', 10))
            ->assertHasErrors('file')
            ->set('upload', UploadedFile::fake()->create('notes.pdf', 120, 'application/pdf'))
            ->assertHasNoErrors();

        $attachment = $task->attachments()->firstOrFail();
        Storage::disk('local')->assertExists($attachment->path);

        $this->actingAs($this->lead)->get(route('attachments.show', $attachment))->assertOk()->assertDownload('notes.pdf');
        $this->actingAs(User::factory()->mentee()->create())->get(route('attachments.show', $attachment))->assertForbidden();

        $this->panel($this->mentee)->call('open', $task->id)->call('deleteAttachment', $attachment->id);
        $this->assertModelMissing($attachment);
        Storage::disk('local')->assertMissing($attachment->path);
    }

    public function test_tasks_in_review_cannot_be_deleted(): void
    {
        $open = Task::factory()->create(['project_id' => $this->project->id]);
        $pending = Task::factory()->status(WorkStatus::PendingReview)->create(['project_id' => $this->project->id]);

        $this->panel($this->lead)->call('open', $pending->id)->call('delete')->assertHasErrors('task');
        $this->panel($this->lead)->call('open', $open->id)->call('delete')->assertHasNoErrors();

        $this->assertModelExists($pending);
        $this->assertModelMissing($open);
    }

    public function test_tasks_from_another_project_cannot_be_opened(): void
    {
        $foreign = Task::factory()->create();

        $this->panel($this->lead)->call('open', $foreign->id)->assertNotFound();
    }

    public function test_milestones_are_managed_by_leads_and_deleting_keeps_tasks(): void
    {
        Livewire::actingAs($this->lead)->test(Milestones::class, ['project' => $this->project])
            ->call('edit')->set('title', 'MVP')->set('due_on', now()->addWeek()->toDateString())->call('save')->assertHasNoErrors();

        $milestone = $this->project->milestones()->firstOrFail();
        $task = Task::factory()->create(['project_id' => $this->project->id, 'milestone_id' => $milestone->id]);

        Livewire::actingAs($this->lead)->test(Milestones::class, ['project' => $this->project])
            ->call('toggleComplete', $milestone->id);
        $this->assertNotNull($milestone->fresh()->completed_at);

        Livewire::actingAs($this->mentee)->test(Milestones::class, ['project' => $this->project])
            ->call('edit')->assertForbidden();

        Livewire::actingAs($this->lead)->test(Milestones::class, ['project' => $this->project])->call('delete', $milestone->id);
        $this->assertModelExists($task);
        $this->assertNull($task->fresh()->milestone_id);
    }

    public function test_board_and_list_render_and_mentee_dashboard_lists_tasks(): void
    {
        $task = Task::factory()->assignedTo($this->mentee)->create(['project_id' => $this->project->id, 'title' => 'Visible task']);

        $this->actingAs($this->mentee)->get(route('projects.show', $this->project))->assertOk()->assertSee('Visible task');
        $this->actingAs($this->mentee)->get(route('projects.show', ['project' => $this->project, 'tab' => 'list']))->assertOk()->assertSee('Visible task');
        $this->actingAs($this->mentee)->get(route('dashboard'))->assertSee('Visible task');
    }
}
