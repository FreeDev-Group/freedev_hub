<?php

namespace App\Livewire\Announcements;

use App\Actions\Communication\AcknowledgeAnnouncement;
use App\Actions\Communication\SaveAnnouncement;
use App\Actions\Communication\WithdrawAnnouncement;
use App\Enums\AnnouncementAudience;
use App\Enums\AnnouncementPriority;
use App\Enums\Role;
use App\Models\Announcement;
use App\Models\Cohort;
use App\Models\Project;
use App\Models\User;
use App\Services\Communication\AnnouncementAudiences;
use App\Support\UserTime;
use Flux\Flux;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * Announcements addressed to the user (pinned and higher priority first), with acknowledgement.
 * Publishers (administrators) also manage scheduled, expired and withdrawn announcements and see
 * read and acknowledgement counts.
 */
class Index extends Component
{
    use WithPagination;

    #[Url(except: 'live')]
    public string $tab = 'live';

    #[Url(as: 'announcement', except: null)]
    public ?int $highlight = null;

    #[Locked]
    public ?int $editingId = null;

    #[Locked]
    public ?int $withdrawingId = null;

    public string $title = '';

    public string $body = '';

    public string $audience = 'everyone';

    public string $priority = 'normal';

    public bool $is_pinned = false;

    public bool $requires_acknowledgement = false;

    public string $publish_at = '';

    public string $expires_at = '';

    /** @var list<int|string> */
    public array $target_ids = [];

    public string $targetSearch = '';

    public function mount(): void
    {
        $this->authorize('viewAny', Announcement::class);

        if (! in_array($this->tab, ['live', 'scheduled', 'past'], true) || ! Auth::user()->can('create', Announcement::class)) {
            $this->tab = 'live';
        }

        if (request()->boolean('new') && Auth::user()->can('create', Announcement::class)) {
            $this->openForm();
        }
    }

    public function updatedAudience(): void
    {
        $this->target_ids = [];
    }

    public function openForm(?int $id = null): void
    {
        $this->resetErrorBag();
        $announcement = $id ? Announcement::with('targets')->findOrFail($id) : null;
        $this->authorize($announcement ? 'update' : 'create', $announcement ?? Announcement::class);
        $user = Auth::user();

        $this->editingId = $announcement?->id;
        $this->title = (string) $announcement?->title;
        $this->body = (string) $announcement?->body;
        $this->audience = $announcement?->audience->value ?? AnnouncementAudience::Everyone->value;
        $this->priority = $announcement?->priority->value ?? AnnouncementPriority::Normal->value;
        $this->is_pinned = (bool) $announcement?->is_pinned;
        $this->requires_acknowledgement = (bool) $announcement?->requires_acknowledgement;
        $this->publish_at = UserTime::input($announcement?->publish_at, $user);
        $this->expires_at = UserTime::input($announcement?->expires_at, $user);
        $this->target_ids = $announcement ? $announcement->targets->pluck('target_id')->map(fn ($id) => (string) $id)->all() : [];
        $this->targetSearch = '';

        Flux::modal('announcement-form')->show();
    }

    public function save(SaveAnnouncement $action): void
    {
        $announcement = $this->editingId ? Announcement::findOrFail($this->editingId) : null;

        $action->handle(Auth::user(), $announcement, [
            'title' => $this->title, 'body' => $this->body, 'audience' => $this->audience, 'priority' => $this->priority,
            'is_pinned' => $this->is_pinned, 'requires_acknowledgement' => $this->requires_acknowledgement,
            'publish_at' => $this->publish_at ?: null, 'expires_at' => $this->expires_at ?: null,
            'target_ids' => array_map('intval', $this->target_ids),
        ]);

        Flux::modal('announcement-form')->close();
        Flux::toast($announcement ? __('Announcement updated.') : __('Announcement saved.'), variant: 'success');
        $this->editingId = null;
    }

    public function confirmWithdraw(int $id): void
    {
        $this->authorize('update', Announcement::findOrFail($id));
        $this->withdrawingId = $id;
        Flux::modal('announcement-withdraw')->show();
    }

    public function withdraw(WithdrawAnnouncement $action): void
    {
        $action->handle(Auth::user(), Announcement::findOrFail((int) $this->withdrawingId));
        $this->withdrawingId = null;
        Flux::modal('announcement-withdraw')->close();
        Flux::toast(__('Announcement withdrawn.'), variant: 'success');
    }

    public function acknowledge(int $id, AcknowledgeAnnouncement $action): void
    {
        $action->handle(Auth::user(), Announcement::findOrFail($id));
        Flux::toast(__('Thank you for confirming.'), variant: 'success');
    }

    public function render(AnnouncementAudiences $audiences, AcknowledgeAnnouncement $reads): View
    {
        $user = Auth::user();
        $publisher = $user->can('create', Announcement::class);

        $query = match ($this->tab) {
            'scheduled' => Announcement::query()->whereNull('withdrawn_at')->where('publish_at', '>', now())->orderBy('publish_at'),
            'past' => Announcement::query()->where(fn ($q) => $q->whereNotNull('withdrawn_at')->orWhere('expires_at', '<=', now()))->latest('publish_at'),
            default => $audiences->visibleTo($user)
                ->orderByDesc('is_pinned')
                ->orderByRaw("case priority when 'critical' then 3 when 'important' then 2 when 'normal' then 1 else 0 end desc")
                ->latest('publish_at'),
        };

        $announcements = $query->with(['author:id,name', 'reads' => fn ($q) => $q->where('user_id', $user->id)])
            ->when($publisher, fn ($q) => $q->withCount([
                'reads as read_count',
                'reads as acknowledged_count' => fn ($q) => $q->whereNotNull('acknowledged_at'),
            ]))
            ->paginate(15);

        if ($this->tab === 'live') {
            $reads->markRead($user, $announcements->getCollection()->filter->isLive());
        }

        return view('livewire.announcements.index', [
            'announcements' => $announcements,
            'publisher' => $publisher,
            'audiences' => AnnouncementAudience::cases(),
            'priorities' => AnnouncementPriority::cases(),
            'targetOptions' => $publisher ? $this->targetOptions() : collect(),
        ])->title(__('Announcements'));
    }

    /** @return Collection<int, array{id: int, label: string}> */
    protected function targetOptions(): Collection
    {
        $like = '%'.addcslashes(trim($this->targetSearch), '\\%_').'%';
        $selected = array_map('intval', $this->target_ids);

        $query = match (AnnouncementAudience::tryFrom($this->audience)) {
            AnnouncementAudience::Cohorts => Cohort::query()->select(['id', 'name']),
            AnnouncementAudience::Projects => Project::query()->select(['id', 'name']),
            AnnouncementAudience::Users => User::query()->active()->select(['id', 'name'])
                ->whereHas('roles', fn ($r) => $r->whereIn('name', [Role::Admin->value, Role::Mentor->value, Role::Mentee->value])),
            default => null,
        };

        if ($query === null) {
            return collect();
        }

        return $query->where(fn ($q) => $q->whereIn('id', $selected ?: [0])->orWhere('name', 'like', $like))
            ->orderBy('name')->limit(50)->get()
            ->map(fn ($m) => ['id' => $m->id, 'label' => $m->name]);
    }
}
