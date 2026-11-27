<?php

namespace App\Livewire\Projects;

use App\Actions\Projects\SaveProject;
use App\Enums\Permission;
use App\Enums\ProjectStatus;
use App\Enums\WorkStatus;
use App\Models\Project;
use Flux\Flux;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

class Index extends Component
{
    use WithPagination;

    #[Url(except: '')]
    public string $search = '';

    #[Url(except: '')]
    public string $status = '';

    public string $name = '';

    public string $description = '';

    public string $starts_on = '';

    public string $due_on = '';

    /** Opens the creation form on load (?new=1, used by quick actions). */
    #[Locked]
    public bool $openOnLoad = false;

    public function mount(): void
    {
        $this->authorize('viewAny', Project::class);
        $this->openOnLoad = request()->boolean('new') && Auth::user()->can('create', Project::class);
    }

    public function updated(string $property): void
    {
        if (in_array($property, ['search', 'status'], true)) {
            $this->resetPage();
        }
    }

    public function create(): void
    {
        $this->openOnLoad = false;
        $this->authorize('create', Project::class);
        $this->resetValidation();
        $this->reset('name', 'description', 'starts_on', 'due_on');
        Flux::modal('project-create')->show();
    }

    public function save(SaveProject $action): void
    {
        $this->authorize('create', Project::class);
        $this->resetErrorBag();

        $project = $action->handle(Auth::user(), null, [
            'name' => $this->name,
            'description' => $this->description,
            'status' => ProjectStatus::Planning->value,
            'starts_on' => $this->starts_on,
            'due_on' => $this->due_on,
        ]);

        session()->flash('toast', ['text' => __('Project created. Add members and tasks to get started.')]);
        $this->redirectRoute('projects.show', ['project' => $project, 'tab' => 'settings'], navigate: true);
    }

    public function render(): View
    {
        $user = Auth::user();

        $projects = Project::query()
            ->unless($user->can(Permission::ViewAllProjects->value), fn ($q) => $q->forMember($user))
            ->with(['members:id,name'])
            ->withCount([
                'tasks',
                'tasks as validated_tasks_count' => fn ($q) => $q->where('status', WorkStatus::Validated),
                'tasks as blocked_tasks_count' => fn ($q) => $q->whereNotNull('blocked_at')->whereIn('status', WorkStatus::open()),
            ])
            ->when($this->search !== '', fn ($q) => $q->where('name', 'like', "%{$this->search}%"))
            ->when(ProjectStatus::tryFrom($this->status), fn ($q, ProjectStatus $s) => $q->where('status', $s))
            ->orderByRaw("case status when 'completed' then 1 else 0 end")
            ->latest()
            ->paginate(12);

        return view('livewire.projects.index', [
            'projects' => $projects,
            'statuses' => ProjectStatus::cases(),
            'canCreate' => $user->can('create', Project::class),
        ])->title(__('Projects'));
    }
}
