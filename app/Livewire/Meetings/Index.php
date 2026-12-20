<?php

namespace App\Livewire\Meetings;

use App\Actions\Meetings\ScheduleMeeting;
use App\Actions\Meetings\UpdateActionItemStatus;
use App\Enums\ActionItemStatus;
use App\Enums\MeetingStatus;
use App\Enums\MeetingType;
use App\Enums\Permission;
use App\Livewire\Meetings\Concerns\EditsMeeting;
use App\Models\Meeting;
use App\Models\MeetingActionItem;
use Flux\Flux;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

class Index extends Component
{
    use EditsMeeting, WithPagination;

    #[Url(except: 'upcoming')]
    public string $tab = 'upcoming';

    #[Url(except: '')]
    public string $search = '';

    #[Url(except: '')]
    public string $filterType = '';

    #[Url(except: '')]
    public string $scope = '';

    #[Locked]
    public bool $openOnLoad = false;

    public function mount(): void
    {
        $this->authorize('viewAny', Meeting::class);
        if (! in_array($this->tab, ['upcoming', 'past', 'actions'], true)) {
            $this->tab = 'upcoming';
        }
        $this->openOnLoad = request()->boolean('new') && Auth::user()->can('create', Meeting::class);
    }

    public function updated(string $property): void
    {
        if (in_array($property, ['tab', 'search', 'filterType', 'scope'], true)) {
            $this->resetPage();
        }
    }

    public function openCreate(): void
    {
        $this->openOnLoad = false;
        $this->authorize('create', Meeting::class);
        $this->fillMeetingForm(null);
        Flux::modal('meeting-form')->show();
    }

    public function create(ScheduleMeeting $action): void
    {
        $this->authorize('create', Meeting::class);
        $this->resetErrorBag();
        $meeting = $action->handle(Auth::user(), null, $this->meetingInput());
        Flux::modal('meeting-form')->close();
        Flux::toast(__('Meeting scheduled. Participants are notified.'), variant: 'success');
        $this->redirectRoute('meetings.show', $meeting, navigate: true);
    }

    public function setActionStatus(int $id, string $status, UpdateActionItemStatus $action): void
    {
        $item = MeetingActionItem::with('meeting')->findOrFail($id);
        $this->authorize('updateStatus', $item);
        $action->handle(Auth::user(), $item, ActionItemStatus::from($status));
        Flux::toast(__('Follow-up action updated.'), variant: 'success');
    }

    public function clearFilters(): void
    {
        $this->reset('search', 'filterType', 'scope');
        $this->resetPage();
    }

    public function render(): View
    {
        $user = Auth::user();
        $monitors = $user->can(Permission::MonitorMentorship->value);
        $like = '%'.addcslashes($this->search, '%_\\').'%';

        $base = Meeting::query()
            ->when(! $monitors || $this->scope !== 'all', fn ($q) => $q->involving($user))
            ->when($this->search !== '', fn ($q) => $q->where('title', 'like', $like))
            ->when($this->filterType !== '' && MeetingType::tryFrom($this->filterType), fn ($q) => $q->where('type', $this->filterType))
            ->with(['organizer:id,name', 'participants:id,name', 'report:id,meeting_id,status']);

        $meetings = match ($this->tab) {
            'actions' => null,
            'past' => $base->where(fn ($q) => $q->whereNotIn('status', MeetingStatus::upcoming())->orWhere('ends_at', '<', now()))->latest('starts_at')->paginate(15),
            default => $base->upcoming()->orderBy('starts_at')->paginate(15),
        };

        $actions = $this->tab === 'actions'
            ? MeetingActionItem::where('assignee_id', $user->id)
                ->whereHas('meeting.report', fn ($q) => $q->where('status', 'published'))
                ->with(['meeting:id,title,organizer_id', 'task:id,title,project_id', 'goal:id,title'])
                ->orderByRaw("case when status in ('pending', 'in_progress') then 0 else 1 end")
                ->orderByRaw('due_on is null')->orderBy('due_on')
                ->paginate(20)
            : null;

        return view('livewire.meetings.index', [
            'meetings' => $meetings,
            'actions' => $actions,
            'canCreate' => $user->can('create', Meeting::class),
            'monitors' => $monitors,
            'types' => MeetingType::cases(),
            'invitable' => $user->can('create', Meeting::class) ? $this->invitableOptions() : collect(),
            'editing' => false,
            'filtered' => $this->search !== '' || $this->filterType !== '' || $this->scope !== '',
            'statuses' => ActionItemStatus::cases(),
        ])->title(__('Meetings'));
    }
}
