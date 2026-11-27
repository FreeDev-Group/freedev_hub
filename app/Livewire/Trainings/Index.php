<?php

namespace App\Livewire\Trainings;

use App\Actions\Reviews\ResumeWork;
use App\Actions\Training\SaveTraining;
use App\Actions\Training\StartTraining;
use App\Enums\Role;
use App\Enums\TrainingType;
use App\Models\Skill;
use App\Models\SkillCategory;
use App\Models\Training;
use App\Models\TrainingAssignment;
use Flux\Flux;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

class Index extends Component
{
    use WithPagination;

    #[Url]
    public string $tab = '';

    #[Url(except: '')]
    public string $search = '';

    #[Url(except: '')]
    public string $type = '';

    #[Url(except: '')]
    public string $skill = '';

    #[Url(except: false)]
    public bool $showArchived = false;

    public ?int $editingId = null;

    public string $title = '';

    public string $description = '';

    public string $trainingType = 'internal';

    public string $resource_url = '';

    public string $estimated_hours = '';

    /** @var list<string> */
    public array $skill_ids = [];

    /** Opens the creation form on load (?new=1, used by quick actions). */
    #[Locked]
    public bool $openOnLoad = false;

    public function mount(): void
    {
        $this->authorize('viewAny', Training::class);
        $this->openOnLoad = request()->boolean('new') && Auth::user()->can('manage', Training::class);

        if (! in_array($this->tab, ['mine', 'catalog'], true)) {
            $this->tab = $this->isMentee() ? 'mine' : 'catalog';
        }

        if (! $this->isMentee()) {
            $this->tab = 'catalog';
        }
    }

    public function updated(string $property): void
    {
        if (in_array($property, ['search', 'type', 'skill', 'showArchived', 'tab'], true)) {
            $this->resetPage();
        }
    }

    protected function isMentee(): bool
    {
        return Auth::user()->hasRoleEnum(Role::Mentee);
    }

    public function edit(?int $id = null): void
    {
        $this->openOnLoad = false;
        $this->authorize('manage', Training::class);
        $this->resetValidation();
        $training = $id ? Training::with('skills')->findOrFail($id) : null;

        $this->editingId = $training?->id;
        $this->title = (string) $training?->title;
        $this->description = (string) $training?->description;
        $this->trainingType = $training?->type->value ?? TrainingType::Internal->value;
        $this->resource_url = (string) $training?->resource_url;
        $this->estimated_hours = (string) $training?->estimated_hours;
        $this->skill_ids = $training ? $training->skills->pluck('id')->map(fn ($id) => (string) $id)->all() : [];

        Flux::modal('training-form')->show();
    }

    public function save(SaveTraining $action): void
    {
        $this->authorize('manage', Training::class);
        $this->resetErrorBag();

        $action->handle(Auth::user(), $this->editingId ? Training::findOrFail($this->editingId) : null, [
            'title' => $this->title,
            'description' => $this->description,
            'type' => $this->trainingType,
            'resource_url' => $this->resource_url,
            'estimated_hours' => $this->estimated_hours === '' ? null : $this->estimated_hours,
            'skill_ids' => array_map('intval', $this->skill_ids),
        ]);

        Flux::modal('training-form')->close();
        Flux::toast($this->editingId ? __('Training updated.') : __('Training added to the catalog.'), variant: 'success');
    }

    public function toggleArchive(int $id): void
    {
        $this->authorize('manage', Training::class);
        $training = Training::findOrFail($id);
        $training->update(['archived_at' => $training->isArchived() ? null : now()]);

        Flux::toast($training->isArchived() ? __('Training archived.') : __('Training restored.'), variant: 'success');
    }

    public function start(int $assignmentId, StartTraining $action): void
    {
        $assignment = TrainingAssignment::findOrFail($assignmentId);
        $this->authorize('start', $assignment);

        $action->handle($assignment);

        Flux::toast(__('Marked as in progress.'), variant: 'success');
    }

    public function resume(int $assignmentId, ResumeWork $action): void
    {
        $assignment = TrainingAssignment::findOrFail($assignmentId);
        $this->authorize('submit', $assignment);

        $action->handle($assignment);
    }

    #[On('work-submitted')]
    public function refreshAfterSubmission(): void
    {
        // Re-render with the new status.
    }

    public function render(): View
    {
        $data = ['canManage' => Auth::user()->can('manage', Training::class)];

        if ($this->tab === 'mine') {
            $data['assignments'] = Auth::user()->trainingAssignments()
                ->with(['training.skills', 'learningPath', 'assigner', 'latestSubmission.review.reviewer'])
                ->orderByRaw("case status when 'validated' then 1 else 0 end")
                ->orderByRaw('due_on is null')
                ->orderBy('due_on')
                ->paginate(15);
        } else {
            $data['trainings'] = Training::query()
                ->with('skills')
                ->withCount('assignments')
                ->when(! $this->showArchived, fn ($q) => $q->available())
                ->when($this->search !== '', fn ($q) => $q->where('title', 'like', "%{$this->search}%"))
                ->when(TrainingType::tryFrom($this->type), fn ($q, TrainingType $t) => $q->where('type', $t))
                ->when($this->skill !== '', fn ($q) => $q->whereHas('skills', fn ($q) => $q->whereKey($this->skill)))
                ->orderBy('title')
                ->paginate(15);
            $data['skills'] = Skill::available()->orderBy('name')->get(['id', 'name']);
            $data['categories'] = SkillCategory::with(['skills' => fn ($q) => $q->available()->orderBy('name')])->orderBy('position')->get();
            $data['types'] = TrainingType::cases();
        }

        return view('livewire.trainings.index', $data)->title(__('Training'));
    }
}
