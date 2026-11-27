<?php

namespace App\Livewire\Admin\Cohorts;

use App\Actions\Cohorts\DeleteCohort;
use App\Actions\Cohorts\SaveCohort;
use App\Enums\CohortStatus;
use App\Enums\Role;
use App\Livewire\Concerns\WithSorting;
use App\Models\Cohort;
use Flux\Flux;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

class Index extends Component
{
    use WithPagination, WithSorting;

    #[Url(except: '')]
    public string $search = '';

    #[Url(except: '')]
    public string $status = '';

    public ?int $editingId = null;

    public ?int $deletingId = null;

    public string $name = '';

    public string $description = '';

    public string $starts_on = '';

    public string $ends_on = '';

    public string $cohortStatus = 'planned';

    /** Opens the creation form on load (?new=1, used by quick actions). */
    #[Locked]
    public bool $openOnLoad = false;

    public function mount(): void
    {
        $this->authorize('viewAny', Cohort::class);
        $this->openOnLoad = request()->boolean('new') && Auth::user()->can('create', Cohort::class);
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
        $this->authorize('create', Cohort::class);
        $this->resetForm();
        Flux::modal('cohort-form')->show();
    }

    public function edit(int $id): void
    {
        $cohort = Cohort::findOrFail($id);
        $this->authorize('update', $cohort);
        $this->resetValidation();

        $this->editingId = $cohort->id;
        $this->name = $cohort->name;
        $this->description = (string) $cohort->description;
        $this->starts_on = (string) $cohort->starts_on?->toDateString();
        $this->ends_on = (string) $cohort->ends_on?->toDateString();
        $this->cohortStatus = $cohort->status->value;

        Flux::modal('cohort-form')->show();
    }

    public function save(SaveCohort $action): void
    {
        $this->resetErrorBag();

        $cohort = $this->editingId ? Cohort::findOrFail($this->editingId) : null;
        $this->authorize($cohort ? 'update' : 'create', $cohort ?? Cohort::class);

        $action->handle($cohort, [
            'name' => $this->name,
            'description' => $this->description,
            'starts_on' => $this->starts_on,
            'ends_on' => $this->ends_on,
            'status' => $this->cohortStatus,
        ]);

        Flux::modal('cohort-form')->close();
        Flux::toast($cohort ? __('Cohort updated.') : __('Cohort created.'), variant: 'success');
        $this->resetForm();
    }

    public function confirmDelete(int $id): void
    {
        $this->resetValidation();
        $this->deletingId = $id;
        Flux::modal('confirm-cohort-delete')->show();
    }

    public function delete(DeleteCohort $action): void
    {
        $this->resetErrorBag();

        $cohort = Cohort::findOrFail($this->deletingId);
        $this->authorize('delete', $cohort);

        Flux::modal('confirm-cohort-delete')->close();
        $action->handle($cohort);

        Flux::toast(__('Cohort deleted.'), variant: 'success');
        $this->deletingId = null;
    }

    protected function resetForm(): void
    {
        $this->reset('editingId', 'name', 'description', 'starts_on', 'ends_on');
        $this->cohortStatus = CohortStatus::Planned->value;
        $this->resetValidation();
    }

    protected function sortableColumns(): array
    {
        return ['name' => 'name', 'status' => 'status', 'period' => 'starts_on', 'mentees' => 'mentees_count'];
    }

    public function render(): View
    {
        $cohorts = Cohort::query()
            ->withCount(['members as mentees_count' => fn ($q) => $q->role(Role::Mentee->value)])
            ->when($this->search !== '', fn ($q) => $q->where('name', 'like', "%{$this->search}%"))
            ->when(CohortStatus::tryFrom($this->status), fn ($q, CohortStatus $s) => $q->where('status', $s))
            ->tap(fn ($q) => $this->sortBy === '' ? $q->orderByDesc('starts_on')->orderBy('name') : $this->applySorting($q, 'name'))
            ->paginate(15);

        return view('livewire.admin.cohorts.index', [
            'cohorts' => $cohorts,
            'statuses' => CohortStatus::cases(),
            'deleting' => $this->deletingId ? Cohort::find($this->deletingId) : null,
            'filtered' => $this->search !== '' || $this->status !== '',
        ])->title(__('Cohorts'));
    }
}
