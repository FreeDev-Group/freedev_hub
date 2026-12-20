<?php

namespace App\Livewire\CohortObjectives;

use App\Actions\CohortObjectives\SaveCohortObjective;
use App\Enums\CompetencyLevel;
use App\Enums\Feature;
use App\Enums\ObjectiveStatus;
use App\Enums\PlanItemType;
use App\Enums\Role;
use App\Models\Cohort;
use App\Models\CohortObjective;
use App\Models\LearningPath;
use App\Models\Project;
use App\Models\SkillCategory;
use App\Models\Training;
use App\Models\User;
use App\Services\Mentorship\CohortProgress;
use App\Services\Mentorship\MentorshipScope;
use App\Services\System\Features;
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
    public string $cohort = '';

    #[Url(except: 'active')]
    public string $status = 'active';

    #[Url(except: '')]
    public string $search = '';

    #[Locked]
    public ?int $editingId = null;

    /** @var array<string, mixed> */
    public array $form = ['cohort_id' => '', 'title' => '', 'description' => '', 'expected_achievements' => '', 'due_on' => '', 'mentor_ids' => []];

    /** @var list<array{item_type: string, item_id: string, target_level: string}> */
    public array $items = [];

    public function mount(): void
    {
        $this->authorize('viewAny', CohortObjective::class);
    }

    public function updated(string $property): void
    {
        if (in_array($property, ['cohort', 'status', 'search'], true)) {
            $this->resetPage();
        }
    }

    public function openCreate(): void
    {
        $this->authorize('create', CohortObjective::class);
        $this->resetValidation();
        $this->editingId = null;
        $this->form = ['cohort_id' => $this->cohort, 'title' => '', 'description' => '', 'expected_achievements' => '', 'due_on' => '', 'mentor_ids' => []];
        $this->items = [['item_type' => PlanItemType::Skill->value, 'item_id' => '', 'target_level' => (string) CompetencyLevel::Autonomous->value]];
        Flux::modal('objective-form')->show();
    }

    public function edit(int $id): void
    {
        $objective = CohortObjective::with(['items', 'mentors:id'])->findOrFail($id);
        $this->authorize('update', $objective);
        $this->resetValidation();
        $this->editingId = $objective->id;
        $this->form = [
            'cohort_id' => (string) $objective->cohort_id, 'title' => $objective->title, 'description' => (string) $objective->description,
            'expected_achievements' => (string) $objective->expected_achievements, 'due_on' => (string) $objective->due_on?->toDateString(),
            'mentor_ids' => $objective->mentors->pluck('id')->map(fn ($id) => (string) $id)->all(),
        ];
        $this->items = $objective->items->map(fn ($i) => ['item_type' => $i->item_type->value, 'item_id' => (string) $i->item_id, 'target_level' => (string) ($i->target_level?->value ?? '')])->all();
        Flux::modal('objective-form')->show();
    }

    public function addRow(): void
    {
        $this->items[] = ['item_type' => PlanItemType::Training->value, 'item_id' => '', 'target_level' => (string) CompetencyLevel::Autonomous->value];
    }

    public function removeRow(int $index): void
    {
        unset($this->items[$index]);
        $this->items = array_values($this->items);
    }

    public function save(SaveCohortObjective $action): void
    {
        $objective = $this->editingId ? CohortObjective::findOrFail($this->editingId) : null;
        $objective ? $this->authorize('update', $objective) : $this->authorize('create', CohortObjective::class);
        $this->resetErrorBag();

        $action->handle(Auth::user(), $objective, [
            ...$this->form,
            'cohort_id' => $this->form['cohort_id'] === '' ? null : (int) $this->form['cohort_id'],
            'mentor_ids' => array_map('intval', $this->form['mentor_ids'] ?? []),
            'items' => collect($this->items)->filter(fn ($i) => $i['item_id'] !== '')->values()->all(),
        ]);
        Flux::modal('objective-form')->close();
        Flux::toast(__('Cohort objective saved.'), variant: 'success');
    }

    public function render(MentorshipScope $scope, CohortProgress $progress): View
    {
        $user = Auth::user();
        $monitors = $scope->monitors($user);
        $cohortIds = $monitors ? null : $scope->cohortIds($user);
        $like = '%'.addcslashes($this->search, '%_\\').'%';

        $objectives = CohortObjective::query()
            ->when($cohortIds !== null, fn ($q) => $q->whereIn('cohort_id', $cohortIds))
            ->when($this->cohort !== '', fn ($q) => $q->where('cohort_id', $this->cohort))
            ->when($this->status !== 'all' && ObjectiveStatus::tryFrom($this->status), fn ($q) => $q->where('status', $this->status))
            ->when($this->search !== '', fn ($q) => $q->where('title', 'like', $like))
            ->with(['cohort:id,name', 'items', 'mentors:id,name'])
            ->orderByRaw('due_on is null')->orderBy('due_on')
            ->paginate(12);

        $canManage = $user->can('create', CohortObjective::class);

        return view('livewire.cohort-objectives.index', [
            'objectives' => $objectives,
            'progress' => $progress->forObjectives($objectives->getCollection()),
            'comparison' => $progress->comparison($cohortIds),
            'cohorts' => Cohort::when($cohortIds !== null, fn ($q) => $q->whereIn('id', $cohortIds))->orderBy('name')->get(['id', 'name']),
            'canManage' => $canManage,
            'statuses' => ObjectiveStatus::cases(),
            'itemTypes' => PlanItemType::forCohorts(),
            'levels' => CompetencyLevel::cases(),
            'options' => $canManage ? [
                'skill' => SkillCategory::with(['skills' => fn ($q) => $q->available()->orderBy('name')])->orderBy('position')->get(),
                'training' => Training::available()->orderBy('title')->get(['id', 'title']),
                'learning_path' => app(Features::class)->enabled(Feature::LearningPaths) ? LearningPath::orderBy('name')->get(['id', 'name']) : collect(),
                'project' => Project::orderBy('name')->get(['id', 'name']),
                'mentors' => User::active()->role(Role::Mentor->value)->orderBy('name')->get(['id', 'name']),
            ] : [],
        ])->title(__('Cohort objectives'));
    }
}
