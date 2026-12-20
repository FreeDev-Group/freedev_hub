<?php

namespace App\Livewire\Engagement;

use App\Actions\Engagement\HandleEngagementAlert;
use App\Enums\EngagementStatus;
use App\Models\Cohort;
use App\Models\EngagementAlert;
use App\Models\User;
use App\Services\Mentorship\EngagementMonitor;
use App\Services\Mentorship\MentorshipScope;
use Flux\Flux;
use Illuminate\Contracts\View\View;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * Engagement follow-up: live indicators for the mentees the user follows, the unresolved alerts
 * raised by the daily monitor and each mentee's follow-up history.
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

    /** Opens the history of one mentee (?mentee=ID, used by notifications). */
    #[Url(except: null)]
    public ?int $mentee = null;

    public ?int $resolvingId = null;

    public string $note = '';

    public function mount(MentorshipScope $scope): void
    {
        abort_unless($scope->monitors(Auth::user()) || $scope->mentors(Auth::user()), 403);
        $this->openHistoryOnLoad = $this->mentee !== null;
    }

    public function updated(string $property): void
    {
        if (in_array($property, ['search', 'status', 'cohort'], true)) {
            $this->resetPage();
        }
    }

    public function clearFilters(): void
    {
        $this->reset('search', 'status', 'cohort');
        $this->resetPage();
    }

    /** Opens the history flyout once on load when the URL names a mentee (notification links). */
    #[Locked]
    public bool $openHistoryOnLoad = false;

    public function showHistory(int $id): void
    {
        $this->openHistoryOnLoad = false;
        $this->mentee = $id;
        Flux::modal('engagement-history')->show();
    }

    public function closeHistory(): void
    {
        $this->mentee = null;
    }

    public function acknowledge(int $id, HandleEngagementAlert $action): void
    {
        $alert = EngagementAlert::findOrFail($id);
        $this->authorize('handle', $alert);
        $action->acknowledge(Auth::user(), $alert);
        Flux::toast(__('Alert acknowledged.'), variant: 'success');
    }

    public function openResolve(int $id): void
    {
        $this->authorize('handle', EngagementAlert::findOrFail($id));
        $this->resolvingId = $id;
        $this->reset('note');
        $this->resetValidation();
        Flux::modal('resolve-alert')->show();
    }

    public function resolve(HandleEngagementAlert $action): void
    {
        $alert = EngagementAlert::findOrFail($this->resolvingId);
        $this->authorize('handle', $alert);
        $this->resetErrorBag();
        $action->resolve(Auth::user(), $alert, $this->note);
        Flux::modal('resolve-alert')->close();
        Flux::toast(__('Alert resolved and added to the follow-up history.'), variant: 'success');
    }

    public function render(MentorshipScope $scope, EngagementMonitor $monitor): View
    {
        $user = Auth::user();
        $like = '%'.addcslashes($this->search, '%_\\').'%';
        $followed = $scope->mentees($user)->whereNotNull('activated_at')->whereHas('activeMentorship')
            ->when($this->search !== '', fn ($q) => $q->where('name', 'like', $like))
            ->when($this->cohort !== '', fn ($q) => $q->where('cohort_id', $this->cohort))
            ->with(['cohort:id,name', 'activeMentorship.mentor:id,name'])
            ->orderBy('name')
            ->get();

        // Indicators are computed for every followed mentee (batched queries), then filtered and paginated.
        $results = $monitor->assess($followed);
        $severity = fn (User $m) => $results[$m->id]['status']?->severity() ?? -1;
        $rows = $followed
            ->when($this->status !== '' && EngagementStatus::tryFrom($this->status), fn ($c) => $c->filter(fn ($m) => $results[$m->id]['status']?->value === $this->status))
            ->sortByDesc($severity)->values();
        $page = $this->getPage();
        $paginator = new LengthAwarePaginator($rows->forPage($page, 20)->values(), $rows->count(), 20, $page, ['path' => request()->url()]);

        $alerts = EngagementAlert::unresolved()->whereIn('mentee_id', $followed->pluck('id'))->get()->keyBy('mentee_id');
        $historyMentee = $this->mentee ? $followed->firstWhere('id', $this->mentee) ?? $scope->mentees($user)->find($this->mentee) : null;

        return view('livewire.engagement.index', [
            'rows' => $paginator,
            'results' => $results,
            'alerts' => $alerts,
            'counts' => collect(EngagementStatus::cases())->mapWithKeys(fn ($s) => [$s->value => $followed->filter(fn ($m) => $results[$m->id]['status'] === $s)->count()]),
            'statuses' => EngagementStatus::cases(),
            'monitors' => $scope->monitors($user),
            'cohorts' => Cohort::when(! $scope->monitors($user), fn ($q) => $q->whereIn('id', $scope->cohortIds($user)))->orderBy('name')->get(['id', 'name']),
            'historyMentee' => $historyMentee,
            'openHistoryOnLoad' => $this->openHistoryOnLoad && $historyMentee !== null,
            'history' => $historyMentee ? EngagementAlert::where('mentee_id', $historyMentee->id)->with(['acknowledger:id,name', 'resolver:id,name'])->latest('detected_at')->limit(30)->get() : collect(),
            'filtered' => $this->search !== '' || $this->status !== '' || $this->cohort !== '',
        ])->title(__('Engagement'));
    }
}
