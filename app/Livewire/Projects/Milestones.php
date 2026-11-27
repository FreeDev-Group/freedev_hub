<?php

namespace App\Livewire\Projects;

use App\Actions\Projects\SaveMilestone;
use App\Enums\WorkStatus;
use App\Models\Project;
use Flux\Flux;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Locked;
use Livewire\Component;

class Milestones extends Component
{
    #[Locked]
    public Project $project;

    public ?int $editingId = null;

    public string $title = '';

    public string $description = '';

    public string $due_on = '';

    public function mount(Project $project): void
    {
        $this->authorize('view', $project);
        $this->project = $project;
    }

    public function edit(?int $id = null): void
    {
        $this->authorize('manage', $this->project);
        $this->resetValidation();
        $milestone = $id ? $this->project->milestones()->findOrFail($id) : null;

        $this->editingId = $milestone?->id;
        $this->title = (string) $milestone?->title;
        $this->description = (string) $milestone?->description;
        $this->due_on = (string) $milestone?->due_on?->toDateString();
        Flux::modal('milestone-form')->show();
    }

    public function save(SaveMilestone $action): void
    {
        $this->authorize('manage', $this->project);
        $this->resetErrorBag();

        $action->handle($this->project, $this->editingId ? $this->project->milestones()->findOrFail($this->editingId) : null, [
            'title' => $this->title,
            'description' => $this->description,
            'due_on' => $this->due_on,
        ]);

        Flux::modal('milestone-form')->close();
        Flux::toast(__('Milestone saved.'), variant: 'success');
    }

    public function toggleComplete(int $id): void
    {
        $this->authorize('manage', $this->project);
        $milestone = $this->project->milestones()->findOrFail($id);
        $milestone->update(['completed_at' => $milestone->completed_at ? null : now()]);
    }

    public function delete(int $id): void
    {
        $this->authorize('manage', $this->project);
        // Tasks keep existing and are detached (milestone_id set to null).
        $this->project->milestones()->findOrFail($id)->delete();
        Flux::toast(__('Milestone deleted.'), variant: 'success');
    }

    public function render(): View
    {
        return view('livewire.projects.milestones', [
            'milestones' => $this->project->milestones()
                ->withCount(['tasks', 'tasks as validated_tasks_count' => fn ($q) => $q->where('status', WorkStatus::Validated)])
                ->orderByRaw('due_on is null')->orderBy('due_on')
                ->get(),
            'canManage' => auth()->user()->can('manage', $this->project),
        ]);
    }
}
