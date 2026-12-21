<?php

namespace App\Livewire\Messages;

use App\Models\Conversation;
use App\Models\Message;
use App\Services\Communication\CommunicationAccess;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * Search across the user's own conversations and channels only (never conversations a moderator
 * could merely open): text, sender, channel and date range.
 */
class Search extends Component
{
    use WithPagination;

    #[Url(as: 'q', except: '')]
    public string $term = '';

    #[Url(except: '')]
    public string $sender = '';

    #[Url(except: '')]
    public string $conversation = '';

    #[Url(except: '')]
    public string $from = '';

    #[Url(except: '')]
    public string $to = '';

    public function mount(): void
    {
        $this->authorize('viewAny', Conversation::class);
    }

    public function updated(): void
    {
        $this->resetPage();
    }

    public function clearFilters(): void
    {
        $this->reset('term', 'sender', 'conversation', 'from', 'to');
        $this->resetPage();
    }

    public function render(CommunicationAccess $access): View
    {
        $user = Auth::user();
        $mine = $access->memberConversations($user)->select('conversations.id');
        $filtered = trim($this->term) !== '' || $this->sender !== '' || $this->conversation !== '' || $this->from !== '' || $this->to !== '';
        $date = fn (string $v) => rescue(fn () => Carbon::createFromFormat('Y-m-d', $v, $user->timezoneName()), null, false);

        $results = $filtered ? Message::query()
            ->whereIn('conversation_id', $mine)
            ->whereNull('deleted_at')
            ->when(mb_strlen(trim($this->term)) >= 2, fn ($q) => $q->where('body', 'like', '%'.addcslashes(trim($this->term), '\\%_').'%'))
            ->when($this->sender !== '', fn ($q) => $q->whereHas('author', fn ($a) => $a->where(fn ($a) => $a->where('name', 'like', '%'.addcslashes($this->sender, '\\%_').'%')->orWhere('username', ltrim($this->sender, '@')))))
            ->when(ctype_digit($this->conversation), fn ($q) => $q->where('conversation_id', (int) $this->conversation))
            ->when($this->from !== '' && ($d = $date($this->from)), fn ($q) => $q->where('created_at', '>=', $d->startOfDay()->setTimezone(config('app.timezone'))))
            ->when($this->to !== '' && ($d = $date($this->to)), fn ($q) => $q->where('created_at', '<=', $d->endOfDay()->setTimezone(config('app.timezone'))))
            ->with(['author:id,name', 'conversation.users:id,name', 'conversation.project:id,name', 'conversation.cohort:id,name', 'conversation.plan:id,title,mentee_id', 'conversation.plan.mentee:id,name'])
            ->latest('id')
            ->paginate(20) : null;

        return view('livewire.messages.search', [
            'results' => $results,
            'filtered' => $filtered,
            'conversations' => $access->memberConversations($user)->with(['users:id,name', 'project:id,name', 'cohort:id,name', 'plan:id,title,mentee_id', 'plan.mentee:id,name'])
                ->orderByDesc('last_message_at')->limit(200)->get(),
        ])->title(__('Search messages'));
    }
}
