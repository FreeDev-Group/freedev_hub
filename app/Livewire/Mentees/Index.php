<?php

namespace App\Livewire\Mentees;

use App\Enums\GoalStatus;
use App\Enums\Permission;
use App\Livewire\Concerns\WithSorting;
use App\Models\Cohort;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

class Index extends Component
{
    use WithPagination, WithSorting;

    #[Url(except: '')]
    public string $search = '';

    #[Url(except: '')]
    public string $cohort = '';

    public function mount(): void
    {
        abort_unless(Auth::user()->can(Permission::ManageMentees->value), 403);
    }

    public function updated(string $property): void
    {
        if (in_array($property, ['search', 'cohort'], true)) {
            $this->resetPage();
        }
    }

    public function clearFilters(): void
    {
        $this->reset('search', 'cohort', 'sortBy', 'sortDirection');
        $this->resetPage();
    }

    protected function sortableColumns(): array
    {
        return ['name' => 'name', 'goals' => 'open_goals_count', 'report' => 'last_report_week'];
    }

    public function render(): View
    {
        $mentees = User::query()
            ->whereHas('activeMentorship', fn ($q) => $q->where('mentor_id', Auth::id()))
            ->when($this->search !== '', fn ($q) => $q->where(fn ($q) => $q
                ->where('name', 'like', "%{$this->search}%")
                ->orWhere('email', 'like', "%{$this->search}%")))
            ->when($this->cohort !== '', fn ($q) => $q->where('cohort_id', $this->cohort))
            ->with(['cohort', 'activeMentorship'])
            ->withCount(['developmentGoals as open_goals_count' => fn ($q) => $q->whereIn('status', [GoalStatus::Open, GoalStatus::InProgress])])
            ->withMax('weeklyReports as last_report_week', 'week_start')
            ->withCount(['weeklyReports as pending_reports_count' => fn ($q) => $q->whereNull('reviewed_at')])
            ->tap(fn ($q) => $this->applySorting($q, 'name'))
            ->paginate(15);

        return view('livewire.mentees.index', [
            'mentees' => $mentees,
            'cohorts' => Cohort::whereHas('members.activeMentorship', fn ($q) => $q->where('mentor_id', Auth::id()))->orderBy('name')->get(['id', 'name']),
            'filtered' => $this->search !== '' || $this->cohort !== '',
        ])->title(__('Mentees'));
    }
}
