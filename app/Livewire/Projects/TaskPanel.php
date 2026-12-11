<?php

namespace App\Livewire\Projects;

use App\Actions\Projects\AddTaskAttachment;
use App\Actions\Projects\AddTaskComment;
use App\Actions\Projects\DeleteTask;
use App\Actions\Projects\MoveTask;
use App\Actions\Projects\SaveTask;
use App\Actions\Projects\SetTaskBlocker;
use App\Actions\Reviews\ResumeWork;
use App\Enums\ProjectRole;
use App\Enums\TaskPriority;
use App\Enums\WorkStatus;
use App\Models\Project;
use App\Models\SkillCategory;
use App\Models\Task;
use App\Models\TaskAttachment;
use Flux\Flux;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;
use Livewire\WithFileUploads;

class TaskPanel extends Component
{
    use WithFileUploads;

    #[Locked]
    public Project $project;

    #[Locked]
    public ?int $taskId = null;

    public bool $editing = false;

    // Form
    public string $title = '';

    public string $description = '';

    public string $priority = 'medium';

    public string $due_on = '';

    public string $milestone_id = '';

    /** @var list<string> */
    public array $assignee_ids = [];

    /** @var list<string> */
    public array $skill_ids = [];

    // Collaboration
    public string $comment = '';

    public string $blocked_reason = '';

    public $upload;

    public function mount(Project $project): void
    {
        $this->authorize('view', $project);
        $this->project = $project;
    }

    #[On('open-task')]
    public function open(int $id): void
    {
        $task = $this->findTask($id);
        $this->authorize('view', $task);

        $this->taskId = $task->id;
        $this->editing = false;
        $this->reset('comment', 'upload');
        $this->blocked_reason = (string) $task->blocked_reason;
        $this->resetValidation();
        Flux::modal('task-panel')->show();
    }

    #[On('create-task')]
    public function create(): void
    {
        $this->authorize('manage', $this->project);

        $this->taskId = null;
        $this->editing = true;
        $this->reset('title', 'description', 'due_on', 'milestone_id', 'assignee_ids', 'skill_ids');
        $this->priority = TaskPriority::Medium->value;
        $this->resetValidation();
        Flux::modal('task-panel')->show();
    }

    public function edit(): void
    {
        $task = $this->task();
        $this->authorize('update', $task);

        $this->editing = true;
        $this->title = $task->title;
        $this->description = (string) $task->description;
        $this->priority = $task->priority->value;
        $this->due_on = (string) $task->due_on?->toDateString();
        $this->milestone_id = (string) $task->milestone_id;
        $this->assignee_ids = $task->assignees->pluck('id')->map(fn ($id) => (string) $id)->all();
        $this->skill_ids = $task->skills->pluck('id')->map(fn ($id) => (string) $id)->all();
        $this->resetValidation();
    }

    public function save(SaveTask $action): void
    {
        $task = $this->taskId ? $this->task() : null;
        $task ? $this->authorize('update', $task) : $this->authorize('manage', $this->project);
        $this->resetErrorBag();

        $saved = $action->handle(Auth::user(), $this->project, $task, [
            'title' => $this->title,
            'description' => $this->description,
            'priority' => $this->priority,
            'due_on' => $this->due_on,
            'milestone_id' => $this->milestone_id === '' ? null : (int) $this->milestone_id,
            'assignee_ids' => array_map('intval', $this->assignee_ids),
            'skill_ids' => array_map('intval', $this->skill_ids),
        ]);

        $this->taskId = $saved->id;
        $this->editing = false;
        $this->dispatch('task-saved');
        Flux::toast($task ? __('Task updated.') : __('Task created.'), variant: 'success');
    }

    public function cancelEdit(): void
    {
        $this->editing = false;

        if (! $this->taskId) {
            Flux::modal('task-panel')->close();
        }
    }

    public function delete(DeleteTask $action): void
    {
        $task = $this->task();
        $this->authorize('update', $task);
        $this->resetErrorBag();

        $action->handle($task);

        $this->taskId = null;
        Flux::modal('task-panel')->close();
        $this->dispatch('task-saved');
        Flux::toast(__('Task deleted.'), variant: 'success');
    }

    public function setStatus(string $status, MoveTask $action): void
    {
        $task = $this->task();
        $this->authorize('work', $task);
        $this->resetErrorBag();

        $action->handle($task, WorkStatus::tryFrom($status) ?? abort(422), PHP_INT_MAX);
        $this->dispatch('task-saved');
    }

    public function resume(ResumeWork $action): void
    {
        $task = $this->task();
        $this->authorize('submit', $task);

        $action->handle($task);
        $this->dispatch('task-saved');
    }

    #[On('work-submitted')]
    public function refreshAfterSubmission(): void
    {
        // Re-render with the new submission.
    }

    public function saveBlocker(SetTaskBlocker $action): void
    {
        $task = $this->task();
        $this->authorize('work', $task);
        $this->resetErrorBag();

        $action->handle($task, $this->blocked_reason, Auth::user());
        $this->dispatch('task-saved');
        Flux::toast(__('Blocker reported. Your mentor can see it on the task.'), variant: 'warning');
    }

    public function clearBlocker(SetTaskBlocker $action): void
    {
        $task = $this->task();
        $this->authorize('work', $task);

        $action->handle($task, null, Auth::user());
        $this->blocked_reason = '';
        $this->dispatch('task-saved');
    }

    public function addComment(AddTaskComment $action): void
    {
        $task = $this->task();
        $this->authorize('comment', $task);
        $this->resetErrorBag();

        $action->handle(Auth::user(), $task, $this->comment);
        $this->comment = '';
        $this->dispatch('task-saved');
    }

    public function updatedUpload(AddTaskAttachment $action): void
    {
        $task = $this->task();
        $this->authorize('work', $task);
        $this->resetErrorBag();

        $action->handle(Auth::user(), $task, $this->upload);
        $this->reset('upload');
        $this->dispatch('task-saved');
        Flux::toast(__('File attached.'), variant: 'success');
    }

    public function deleteAttachment(int $id): void
    {
        $attachment = TaskAttachment::where('task_id', $this->taskId)->findOrFail($id);
        $this->authorize('delete', $attachment);

        $attachment->delete();
        $this->dispatch('task-saved');
    }

    protected function findTask(int $id): Task
    {
        return $this->project->tasks()->with(['assignees', 'skills', 'project'])->findOrFail($id);
    }

    protected function task(): Task
    {
        abort_unless($this->taskId, 404);

        return $this->findTask($this->taskId);
    }

    public function render(): View
    {
        $task = $this->taskId
            ? $this->project->tasks()
                ->with(['assignees', 'skills', 'milestone', 'author', 'project', 'comments' => fn ($q) => $q->with('author')->oldest(), 'attachments.uploader', 'submissions' => fn ($q) => $q->with(['submitter', 'evidences', 'review.reviewer'])])
                ->find($this->taskId)
            : null;

        $user = Auth::user();

        return view('livewire.projects.task-panel', [
            'task' => $task,
            'canEdit' => $task ? $user->can('update', $task) : $user->can('manage', $this->project),
            'canWork' => $task ? $user->can('work', $task) : false,
            'canComment' => $task ? $user->can('comment', $task) : false,
            'canSubmit' => $task ? $user->can('submit', $task) : false,
            'pendingSubmission' => $task?->submissions->first(fn ($s) => $s->isPending()),
            'priorities' => TaskPriority::cases(),
            'mentees' => $this->project->members()->wherePivot('role', ProjectRole::Member->value)->orderBy('name')->get(['users.id', 'users.name']),
            'milestones' => $this->project->milestones()->orderBy('due_on')->get(['id', 'title']),
            'categories' => $this->editing ? SkillCategory::with(['skills' => fn ($q) => $q->available()->orderBy('name')])->orderBy('position')->get() : collect(),
            'movable' => MoveTask::MOVABLE,
            'mimes' => AddTaskAttachment::MIMES,
        ]);
    }
}
