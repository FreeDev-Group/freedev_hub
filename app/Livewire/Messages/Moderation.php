<?php

namespace App\Livewire\Messages;

use App\Actions\Communication\ArchiveChannel;
use App\Actions\Communication\ResolveReport;
use App\Enums\ConversationType;
use App\Enums\ReportStatus;
use App\Models\Conversation;
use App\Models\MessageReport;
use Flux\Flux;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * Moderation (administrators): explicitly reported messages and organizational channels. Only the
 * reported message is shown, never the surrounding private conversation; every decision is audited.
 */
class Moderation extends Component
{
    use WithPagination;

    #[Url(except: 'reports')]
    public string $tab = 'reports';

    #[Url(except: 'open')]
    public string $status = 'open';

    #[Url(except: '')]
    public string $search = '';

    #[Url(except: false)]
    public bool $inactive = false;

    #[Locked]
    public ?int $resolvingId = null;

    public bool $remove = false;

    public string $resolution = '';

    public function mount(): void
    {
        $this->authorize('moderate', Conversation::class);
        if (! in_array($this->tab, ['reports', 'channels'], true)) {
            $this->tab = 'reports';
        }
    }

    public function updated(string $property): void
    {
        if (in_array($property, ['tab', 'status', 'search', 'inactive'], true)) {
            $this->resetPage();
        }
    }

    public function startResolve(int $id, bool $remove): void
    {
        $report = MessageReport::findOrFail($id);
        $this->authorize('resolve', $report);
        $this->resolvingId = $report->id;
        $this->remove = $remove;
        $this->resolution = '';
        Flux::modal('report-resolve')->show();
    }

    public function resolve(ResolveReport $action): void
    {
        $action->handle(Auth::user(), MessageReport::with('message')->findOrFail((int) $this->resolvingId), $this->remove, $this->resolution ?: null);
        Flux::modal('report-resolve')->close();
        Flux::toast($this->remove ? __('Message removed and report closed.') : __('Report dismissed.'), variant: 'success');
        $this->resolvingId = null;
    }

    public function toggleArchive(int $id, ArchiveChannel $action): void
    {
        $channel = Conversation::findOrFail($id);
        $action->handle(Auth::user(), $channel, ! $channel->isArchived());
        Flux::toast($channel->fresh()->isArchived() ? __('Channel archived.') : __('Channel reopened.'), variant: 'success');
    }

    public function render(): View
    {
        $like = '%'.addcslashes($this->search, '\\%_').'%';

        $reports = $this->tab === 'reports' ? MessageReport::query()
            ->when(ReportStatus::tryFrom($this->status), fn ($q, $s) => $q->where('status', $s->value))
            ->with(['reporter:id,name', 'reviewer:id,name', 'message:id,conversation_id,user_id,html,deleted_at,created_at', 'message.author:id,name',
                'message.conversation:id,type,name,project_id,cohort_id', 'message.conversation.project:id,name', 'message.conversation.cohort:id,name'])
            ->latest()->paginate(15) : null;

        $channels = $this->tab === 'channels' ? Conversation::query()
            ->whereIn('type', [ConversationType::Project->value, ConversationType::Cohort->value])
            ->when($this->search !== '', fn ($q) => $q->where(fn ($q) => $q->where('name', 'like', $like)
                ->orWhereHas('project', fn ($p) => $p->where('name', 'like', $like))
                ->orWhereHas('cohort', fn ($c) => $c->where('name', 'like', $like))))
            ->when($this->inactive, fn ($q) => $q->whereNull('archived_at')->where(fn ($q) => $q->whereNull('last_message_at')->orWhere('last_message_at', '<', now()->subDays(30))))
            ->withCount(['messages' => fn ($q) => $q->whereNull('deleted_at')])
            ->with(['project:id,name', 'cohort:id,name'])
            ->orderByRaw('archived_at is not null')->orderByDesc('last_message_at')->orderBy('id')
            ->paginate(20) : null;

        return view('livewire.messages.moderation', [
            'reports' => $reports,
            'channels' => $channels,
            'openCount' => MessageReport::where('status', ReportStatus::Open->value)->count(),
            'statuses' => ReportStatus::cases(),
        ])->title(__('Communication moderation'));
    }
}
