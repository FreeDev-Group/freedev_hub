<?php

namespace App\Services\Communication;

use App\Models\Conversation;
use App\Models\ConversationParticipant;
use App\Models\Message;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Conversation lists with unread counters. A conversation's unread count is the number of visible
 * messages from others after the viewer's read pointer. Channels the viewer never opened have no
 * state row yet: syncStates() creates it "caught up" (history visible, nothing unread), so joining
 * an old channel does not flood the counters.
 */
class ConversationInbox
{
    public const FILTERS = ['all', 'unread', 'direct', 'channels', 'pinned', 'archived'];

    public function __construct(protected CommunicationAccess $access, protected ChannelDirectory $channels) {}

    public function syncStates(User $user): void
    {
        $this->channels->ensureFor($user);

        $missing = $this->access->memberConversations($user)
            ->whereNotIn('id', ConversationParticipant::where('user_id', $user->id)->select('conversation_id'))
            ->pluck('id');

        if ($missing->isEmpty()) {
            return;
        }

        $latest = Message::whereIn('conversation_id', $missing)->groupBy('conversation_id')
            ->selectRaw('conversation_id, max(id) as last_id')->pluck('last_id', 'conversation_id');

        ConversationParticipant::insertOrIgnore($missing->map(fn ($id) => [
            'conversation_id' => $id, 'user_id' => $user->id,
            'last_read_message_id' => $latest[$id] ?? null, 'last_read_at' => now(),
            'created_at' => now(), 'updated_at' => now(),
        ])->all());
    }

    /**
     * @return Builder<Conversation>
     */
    public function query(User $user, string $filter = 'all', string $search = ''): Builder
    {
        $query = $this->access->memberConversations($user)
            ->leftJoin('conversation_participants as state', fn ($j) => $j->on('state.conversation_id', '=', 'conversations.id')->where('state.user_id', '=', $user->id))
            ->select('conversations.*', 'state.last_read_message_id as state_last_read', 'state.muted_at as state_muted_at', 'state.archived_at as state_archived_at', 'state.pinned_at as state_pinned_at')
            ->selectSub($this->unreadSubquery($user), 'unread_count')
            ->with(['users:id,name,username,is_active', 'project:id,name', 'cohort:id,name', 'plan:id,title,mentee_id', 'plan.mentee:id,name']);

        match ($filter) {
            'archived' => $query->where(fn ($q) => $q->whereNotNull('state.archived_at')->orWhereNotNull('conversations.archived_at')),
            default => $query->whereNull('state.archived_at')->whereNull('conversations.archived_at'),
        };

        match ($filter) {
            'unread' => $query->whereRaw('('.$this->unreadSql().') > 0', $this->unreadBindings($user)),
            'direct' => $query->where('conversations.type', 'direct'),
            'channels' => $query->whereIn('conversations.type', ['project', 'cohort', 'plan']),
            'pinned' => $query->whereNotNull('state.pinned_at'),
            default => null,
        };

        if (($term = trim($search)) !== '') {
            $like = '%'.addcslashes($term, '\\%_').'%';
            $query->where(fn ($q) => $q->where('conversations.name', 'like', $like)
                ->orWhereHas('project', fn ($p) => $p->where('name', 'like', $like))
                ->orWhereHas('cohort', fn ($c) => $c->where('name', 'like', $like))
                ->orWhereHas('plan', fn ($p) => $p->where('title', 'like', $like))
                ->orWhere(fn ($d) => $d->where('conversations.type', 'direct')
                    ->whereHas('users', fn ($u) => $u->whereKeyNot($user->id)->where(fn ($n) => $n->where('name', 'like', $like)->orWhere('username', 'like', $like)))));
        }

        return $query
            ->orderByRaw('state.pinned_at is null')
            ->orderByRaw('coalesce(conversations.last_message_at, conversations.created_at) desc')
            ->orderByDesc('conversations.id');
    }

    /** Conversations with unread messages (muted and archived excluded): the top bar counter. */
    public function unreadConversations(User $user): int
    {
        if (! $this->access->canMessage($user)) {
            return 0;
        }

        return $this->access->memberConversations($user)
            ->join('conversation_participants as state', fn ($j) => $j->on('state.conversation_id', '=', 'conversations.id')->where('state.user_id', '=', $user->id))
            ->whereNull('state.muted_at')->whereNull('state.archived_at')->whereNull('conversations.archived_at')
            ->whereExists(fn ($q) => $q->selectRaw('1')->from('messages')
                ->whereColumn('messages.conversation_id', 'conversations.id')
                ->whereNull('messages.deleted_at')
                ->where(fn ($a) => $a->whereNull('messages.user_id')->orWhere('messages.user_id', '!=', $user->id))
                ->whereRaw('messages.id > coalesce(state.last_read_message_id, 0)'))
            ->count();
    }

    /**
     * Unread conversations with their counts, for the e-mail digest (titles and counts only).
     *
     * @return Collection<int, Conversation>
     */
    public function unreadSummary(User $user, int $limit = 20): Collection
    {
        return $this->query($user, 'unread')->whereNull('state.muted_at')->limit($limit)->get();
    }

    protected function unreadSubquery(User $user): \Illuminate\Database\Query\Builder
    {
        return DB::table('messages')->selectRaw('count(*)')
            ->whereColumn('messages.conversation_id', 'conversations.id')
            ->whereNull('messages.deleted_at')
            ->where(fn ($a) => $a->whereNull('messages.user_id')->orWhere('messages.user_id', '!=', $user->id))
            ->whereNotNull('state.id')
            ->whereRaw('messages.id > coalesce(state.last_read_message_id, 0)');
    }

    protected function unreadSql(): string
    {
        return 'select count(*) from messages where messages.conversation_id = conversations.id and messages.deleted_at is null'
            .' and (messages.user_id is null or messages.user_id != ?) and state.id is not null'
            .' and messages.id > coalesce(state.last_read_message_id, 0)';
    }

    /** @return list<int> */
    protected function unreadBindings(User $user): array
    {
        return [$user->id];
    }
}
