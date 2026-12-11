<?php

namespace App\Livewire\Mentees;

use App\Actions\Mentorship\CreateMentee;
use App\Actions\Users\ResendInvitation;
use App\Enums\GoalStatus;
use App\Enums\Locale;
use App\Enums\Permission;
use App\Livewire\Concerns\WithSorting;
use App\Models\Cohort;
use App\Models\User;
use App\Services\System\SystemSettings;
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
    public string $cohort = '';

    /** New mentee form. Role and mentor are never part of it: both are fixed server-side. */
    public string $name = '';

    public string $email = '';

    public string $locale = '';

    public string $cohort_id = '';

    /** Opens the creation form on load (?new=1, used by quick actions). */
    #[Locked]
    public bool $openOnLoad = false;

    public function mount(): void
    {
        abort_unless(Auth::user()->can(Permission::ManageMentees->value), 403);
        $this->locale = Auth::user()->locale ?: config('app.locale');
        $this->openOnLoad = request()->boolean('new') && Auth::user()->can('createMentee');
    }

    public function openCreate(): void
    {
        $this->openOnLoad = false;
        $this->authorize('createMentee');
        $this->resetValidation();
        $this->reset('name', 'email', 'cohort_id');
        Flux::modal('create-mentee')->show();
    }

    public function createMentee(CreateMentee $action): void
    {
        $this->authorize('createMentee');
        $this->resetErrorBag();

        $mentee = $action->handle(Auth::user(), [
            'name' => $this->name,
            'email' => $this->email,
            'locale' => $this->locale,
            'cohort_id' => $this->cohort_id === '' ? null : (int) $this->cohort_id,
        ]);

        $this->reset('name', 'email', 'cohort_id');
        Flux::modal('create-mentee')->close();
        Flux::toast(app(SystemSettings::class)->get('general.invitations_enabled')
            ? __(':name is now your mentee. An invitation is being emailed to :email.', ['name' => $mentee->name, 'email' => $mentee->email])
            : __(':name is now your mentee. Send the invitation from this list when ready.', ['name' => $mentee->name]), variant: 'success');
    }

    public function resendInvitation(int $userId, ResendInvitation $action): void
    {
        $mentee = User::findOrFail($userId);
        $this->authorize('resendMenteeInvitation', $mentee);

        $action->handle(Auth::user(), $mentee);

        Flux::toast(__('Invitation queued for :email. Its status updates here once the mail server accepts it.', ['email' => $mentee->email]), variant: 'success');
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

        $user = Auth::user();

        return view('livewire.mentees.index', [
            'mentees' => $mentees,
            'canCreate' => $user->can('createMentee'),
            'locales' => Locale::cases(),
            'assignableCohorts' => $user->can('createMentee') ? CreateMentee::cohortsFor($user) : collect(),
            'invitationHours' => (int) app(SystemSettings::class)->get('general.invitation_expiry_hours'),
            'cohorts' => Cohort::whereHas('members.activeMentorship', fn ($q) => $q->where('mentor_id', Auth::id()))->orderBy('name')->get(['id', 'name']),
            'filtered' => $this->search !== '' || $this->cohort !== '',
        ])->title(__('Mentees'));
    }
}
