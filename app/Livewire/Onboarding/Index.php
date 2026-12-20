<?php

namespace App\Livewire\Onboarding;

use App\Models\Cohort;
use App\Services\Mentorship\MentorshipScope;
use App\Services\Mentorship\OnboardingProgress;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/** Onboarding follow-up: mentors see their active mentees, administrators every cohort. */
class Index extends Component
{
    use WithPagination;

    #[Url(except: '')]
    public string $search = '';

    #[Url(except: 'in_progress')]
    public string $status = 'in_progress';

    #[Url(except: '')]
    public string $cohort = '';

    public function mount(MentorshipScope $scope): void
    {
        $user = Auth::user();
        abort_unless($scope->monitors($user) || $scope->mentors($user), 403);
    }

    public function updated(): void
    {
        $this->resetPage();
    }

    public function clearFilters(): void
    {
        $this->reset('search', 'status', 'cohort');
        $this->resetPage();
    }

    public function render(MentorshipScope $scope, OnboardingProgress $progress): View
    {
        $user = Auth::user();
        $like = '%'.addcslashes($this->search, '%_\\').'%';

        $mentees = $scope->mentees($user)
            ->when($this->search !== '', fn ($q) => $q->where(fn ($q) => $q->where('name', 'like', $like)->orWhere('email', 'like', $like)))
            ->when($this->cohort !== '', fn ($q) => $q->where('cohort_id', $this->cohort))
            ->when($this->status === 'in_progress', fn ($q) => $q->whereDoesntHave('onboarding', fn ($o) => $o->whereNotNull('completed_at')))
            ->when($this->status === 'delayed', fn ($q) => $q->whereHas('onboarding', fn ($o) => $o->whereNull('completed_at')->whereDate('due_on', '<', today())))
            ->when($this->status === 'completed', fn ($q) => $q->whereHas('onboarding', fn ($o) => $o->whereNotNull('completed_at')))
            ->with(['onboarding', 'cohort:id,name', 'activeMentorship.mentor:id,name'])
            ->orderBy('name')
            ->paginate(20);

        $all = $scope->mentees($user);
        $stats = [
            'in_progress' => (clone $all)->whereDoesntHave('onboarding', fn ($o) => $o->whereNotNull('completed_at'))->count(),
            'delayed' => (clone $all)->whereHas('onboarding', fn ($o) => $o->whereNull('completed_at')->whereDate('due_on', '<', today()))->count(),
            'completed' => (clone $all)->whereHas('onboarding', fn ($o) => $o->whereNotNull('completed_at')->where('backfilled', false))->count(),
        ];

        return view('livewire.onboarding.index', [
            'mentees' => $mentees,
            'summaries' => $progress->summaries($mentees->getCollection()),
            'stats' => $stats,
            'monitors' => $scope->monitors($user),
            'cohorts' => Cohort::when(! $scope->monitors($user), fn ($q) => $q->whereIn('id', $scope->cohortIds($user)))->orderBy('name')->get(['id', 'name']),
            'filtered' => $this->search !== '' || $this->cohort !== '' || $this->status !== 'in_progress',
        ])->title(__('Onboarding'));
    }
}
