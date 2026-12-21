<?php

namespace App\Livewire\Projects;

use App\Actions\Projects\MoveTask;
use App\Enums\ProjectRole;
use App\Enums\TaskPriority;
use App\Enums\WorkStatus;
use App\Models\Project;
use App\Models\Task;
use App\Services\Communication\CommunicationAccess;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Attributes\Url;
use Livewire\Component;

class Show extends Component
{
    #[Locked]
    public Project $project;

    #[Url(except: 'board')]
    public string $tab = 'board';

    #[Url(except: '')]
    public string $search = '';

    #[Url(except: '')]
    public string $assignee = '';

    #[Url(except: '')]
    public string $milestone = '';

    #[Url(except: '')]
    public string $priority = '';

    /** Task to open on load (deep links from notifications, search and calendar). */
    #[Locked]
    public ?int $initialTask = null;

    public function mount(Project $project): void
    {
        $this->authorize('view', $project);
        $this->project = $project;
        $this->initialTask = request()->integer('task') ?: null;

        if (! in_array($this->tab, ['board', 'list', 'milestones', 'evaluations', 'activity', 'settings'], true)
            || ($this->tab === 'settings' && ! auth()->user()->can('manage', $project))
            || ($this->tab === 'activity' && ! $project->repositories()->exists())) {
            $this->tab = 'board';
        }
    }

    public function openInitialTask(): void
    {
        if ($this->initialTask && $this->project->tasks()->whereKey($this->initialTask)->exists()) {
            $this->dispatch('open-task', id: $this->initialTask);
        }

        $this->initialTask = null;
    }

    #[On('task-saved')]
    #[On('project-updated')]
    public function refresh(): void
    {
        $this->project->refresh();
    }

    public function clearFilters(): void
    {
        $this->reset('search', 'assignee', 'milestone', 'priority');
    }

    /**
     * Called by wire:sort with (task id, position, column status).
     */
    public function moveTask(int $taskId, int $position, string $status, MoveTask $action): void
    {
        $task = $this->project->tasks()->with('assignees', 'project')->findOrFail($taskId);
        $this->authorize('work', $task);

        $action->handle($task, WorkStatus::tryFrom($status) ?? abort(422), $position);
    }

    public function render(): View
    {
        $this->project->load(['memberships.user', 'repositories']);

        $tasks = $this->project->tasks()
            ->with(['assignees:id,name', 'milestone:id,title'])
            ->withCount(['comments', 'attachments'])
            ->when($this->search !== '', fn ($q) => $q->where('title', 'like', "%{$this->search}%"))
            ->when($this->assignee !== '', fn ($q) => $q->whereHas('assignees', fn ($q) => $q->whereKey($this->assignee)))
            ->when($this->milestone !== '', fn ($q) => $q->where('milestone_id', $this->milestone))
            ->when(TaskPriority::tryFrom($this->priority), fn ($q, TaskPriority $p) => $q->where('priority', $p))
            ->orderBy('position')
            ->get();

        $filtered = $this->search !== '' || $this->assignee !== '' || $this->milestone !== '' || $this->priority !== '';

        return view('livewire.projects.show', [
            'columns' => collect(WorkStatus::cases())->mapWithKeys(fn (WorkStatus $s) => [$s->value => $tasks->where('status', $s)->values()]),
            'listTasks' => $tasks->sortBy([
                fn (Task $a, Task $b) => array_search($a->status, WorkStatus::cases()) <=> array_search($b->status, WorkStatus::cases()),
                fn (Task $a, Task $b) => $b->priority->weight() <=> $a->priority->weight(),
            ])->values(),
            'filtered' => $filtered,
            'canManage' => auth()->user()->can('manage', $this->project),
            'canDiscuss' => app(CommunicationAccess::class)->canMessage(auth()->user()) && $this->project->isMember(auth()->user()),
            'leads' => $this->project->memberships->where('role', ProjectRole::Lead)->pluck('user'),
            'mentees' => $this->project->memberships->where('role', ProjectRole::Member)->pluck('user')->sortBy('name'),
            'milestones' => $this->project->milestones()->orderByRaw('due_on is null')->orderBy('due_on')->get(['id', 'title']),
            'priorities' => TaskPriority::cases(),
            'movable' => array_map(fn ($s) => $s->value, MoveTask::MOVABLE),
            'totalTasks' => $this->project->tasks()->count(),
        ])->title($this->project->name);
    }
}
