<?php

namespace App\Livewire\Plans;

use App\Enums\PlanStatus;
use App\Enums\Role;
use App\Models\Cohort;
use App\Models\DevelopmentPlan;
use App\Services\Mentorship\AchievementEvaluator;
use App\Services\Mentorship\MentorshipScope;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * Plans of the mentees the user follows (mentors: active mentees; administrators: everyone)
 * or the mentee's own shared plans.
 */
class Index extends Component
{
    use WithPagination;

    #[Url(except: '')]
    public string $search = '';

    #[Url(except: '')]
    public string $status = '';

    #[Url(except: '')]
    public string $cohort = '';

    #[Url(except: 'updated')]
    public string $sort = 'updated';

    public function mount(): void
    {
        $this->authorize('viewAny', DevelopmentPlan::class);
    }

    public function updated(string $property): void
    {
        $this->resetPage();
    }

    public function clearFilters(): void
    {
        $this->reset('search', 'status', 'cohort', 'sort');
        $this->resetPage();
    }

    public function render(MentorshipScope $scope): View
    {
        $user = Auth::user();
        $isMentee = $user->hasRoleEnum(Role::Mentee);

        $plans = $scope->restrict(DevelopmentPlan::query(), $user)
            ->when($isMentee, fn ($q) => $q->shared())
            ->when($this->status !== '' && PlanStatus::tryFrom($this->status), fn ($q) => $q->where('status', $this->status))
            ->when($this->search !== '', fn ($q) => $q->where(fn ($q) => $q->where('title', 'like', '%'.addcslashes($this->search, '%_\\').'%')
                ->orWhereHas('mentee', fn ($m) => $m->where('name', 'like', '%'.addcslashes($this->search, '%_\\').'%'))))
            ->when($this->cohort !== '', fn ($q) => $q->whereHas('mentee', fn ($m) => $m->where('cohort_id', $this->cohort)))
            ->with(['mentee:id,name,cohort_id', 'mentee.cohort:id,name', 'items'])
            ->when($this->sort === 'target', fn ($q) => $q->orderByRaw('target_on is null')->orderBy('target_on'), fn ($q) => $q->latest('updated_at'))
            ->paginate(15);

        $evaluator = app(AchievementEvaluator::class);

        return view('livewire.plans.index', [
            'plans' => $plans,
            'progress' => $plans->getCollection()->mapWithKeys(fn ($p) => [$p->id => $evaluator->progress($p->items, $p->mentee_id)]),
            'statuses' => PlanStatus::cases(),
            'cohorts' => $isMentee ? collect() : Cohort::when(! $scope->monitors($user), fn ($q) => $q->whereIn('id', $scope->cohortIds($user)))->orderBy('name')->get(['id', 'name']),
            'isMentee' => $isMentee,
            'filtered' => $this->search !== '' || $this->status !== '' || $this->cohort !== '',
        ])->title(__('Development plans'));
    }
}
