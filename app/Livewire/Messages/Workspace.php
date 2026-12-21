<?php

namespace App\Livewire\Messages;

use App\Actions\Communication\ArchiveChannel;
use App\Actions\Communication\DeleteMessage;
use App\Actions\Communication\EditMessage;
use App\Actions\Communication\OpenDirectConversation;
use App\Actions\Communication\ReportMessage;
use App\Actions\Communication\SaveChannel;
use App\Actions\Communication\SendMessage;
use App\Actions\Communication\TogglePin;
use App\Actions\Communication\ToggleReaction;
use App\Actions\Communication\UpdateConversationState;
use App\Enums\ChannelKind;
use App\Enums\ConversationType;
use App\Enums\MeetingStatus;
use App\Enums\PlanStatus;
use App\Enums\ReportReason;
use App\Models\Cohort;
use App\Models\Conversation;
use App\Models\ConversationParticipant;
use App\Models\DevelopmentPlan;
use App\Models\Meeting;
use App\Models\MeetingActionItem;
use App\Models\Message;
use App\Models\MessageReaction;
use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use App\Services\Communication\ChannelDirectory;
use App\Services\Communication\CommunicationAccess;
use App\Services\Communication\CommunicationSettings;
use App\Services\Communication\ConversationInbox;
use App\Services\Communication\MessageSubjects;
use App\Services\Communication\Presence;
use Flux\Flux;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithFileUploads;

/**
 * Messaging workspace: conversation sidebar, thread, composer and information panel.
 * Updates arrive by polling (wire:poll.visible) — no broadcasting server is required.
 * Every action re-checks authorization server-side through CommunicationAccess and policies.
 */
class Workspace extends Component
{
    use WithFileUploads;

    #[Locked]
    public ?int $conversationId = null;

    #[Url(except: 'all')]
    public string $filter = 'all';

    #[Url(except: '')]
    public string $search = '';

    /** Record to share ("meeting:12"), carried from a meeting, plan or task page. */
    #[Url(except: '')]
    public string $share = '';

    #[Url(as: 'message', except: null)]
    public ?int $focusMessage = null;

    public string $body = '';

    public ?int $replyTo = null;

    public string $reference = '';

    /** @var array<int, mixed> */
    public array $uploads = [];

    public int $limit = 40;

    public ?int $editingId = null;

    public string $editBody = '';

    #[Locked]
    public ?int $deletingId = null;

    #[Locked]
    public ?int $reportingId = null;

    public string $reportReason = '';

    public string $reportDetails = '';

    #[Locked]
    public ?int $historyId = null;

    public string $contactSearch = '';

    public string $channelName = '';

    public string $channelTopic = '';

    public string $channelKind = 'custom';

    /** "project:3" or "cohort:2" when creating; null when editing the current channel. */
    #[Locked]
    public ?string $channelScope = null;

    public function mount(ConversationInbox $inbox, CommunicationAccess $access, ?Conversation $conversation = null): void
    {
        $this->authorize('viewAny', Conversation::class);
        $user = Auth::user();

        if (! in_array($this->filter, ConversationInbox::FILTERS, true)) {
            $this->filter = 'all';
        }

        // Project page "Discussion": open the project's general channel.
        if (! $conversation?->exists && ($projectId = request()->integer('project'))) {
            $project = Project::findOrFail($projectId);
            abort_unless($access->isChannelMember($user, new Conversation(['type' => ConversationType::Project, 'project_id' => $project->id])), 403);
            $this->redirectRoute('messages.index', ['conversation' => app(ChannelDirectory::class)->projectGeneral($project)->id], navigate: true);

            return;
        }

        $inbox->syncStates($user);

        if ($conversation?->exists) {
            $this->authorize('view', $conversation);
            $this->conversationId = $conversation->id;
            app(UpdateConversationState::class)->markRead($user, $conversation);

            if ($this->focusMessage) {
                $newer = Message::where('conversation_id', $conversation->id)->where('id', '>=', $this->focusMessage)->count();
                $this->limit = min(500, max($this->limit, $newer + 5));
            }
        }

        if ($this->share !== '') {
            try {
                app(MessageSubjects::class)->resolve($user, $this->share);
                $this->reference = $this->share;
            } catch (ValidationException) {
                $this->share = '';
            }
        }
    }

    // ── Data ───────────────────────────────────────────────────────────────

    #[Computed]
    public function conversation(): ?Conversation
    {
        if (! $this->conversationId) {
            return null;
        }

        $conversation = Conversation::with(['users:id,name,username,is_active,cohort_id', 'users.roles:id,name', 'project:id,name', 'cohort:id,name', 'plan.mentee:id,name'])
            ->find($this->conversationId);

        return $conversation && Auth::user()->can('view', $conversation) ? $conversation : null;
    }

    /** @return Collection<int, Conversation> */
    #[Computed]
    public function conversations(): Collection
    {
        return app(ConversationInbox::class)->query(Auth::user(), $this->filter, $this->search)->limit(100)->get();
    }

    /** @return Collection<int, Message> */
    #[Computed]
    public function messages(): Collection
    {
        if (! $this->conversation) {
            return collect();
        }

        return Message::where('conversation_id', $this->conversation->id)
            ->with([
                'author:id,name,username', 'attachments', 'reactions:id,message_id,user_id,emoji', 'reactions.user:id,name',
                'parent:id,conversation_id,user_id,body,deleted_at', 'parent.author:id,name',
                'subject' => fn (MorphTo $m) => $m->morphWith([
                    Task::class => ['project'],
                    Meeting::class => ['participants:id', 'report'],
                    MeetingActionItem::class => ['meeting.participants:id', 'meeting.report'],
                    DevelopmentPlan::class => ['mentee'],
                ]),
            ])
            ->withCount('revisions')
            ->latest('id')->limit($this->limit)->get()->reverse()->values();
    }

    // ── Composer ───────────────────────────────────────────────────────────

    public function send(SendMessage $action): void
    {
        $conversation = $this->requireConversation();
        $this->resetErrorBag();

        $action->handle(Auth::user(), $conversation, $this->body, $this->replyTo, array_values($this->uploads), $this->reference ?: null);

        $this->reset('body', 'replyTo', 'uploads', 'reference', 'share');
        unset($this->messages, $this->conversations);
        $this->dispatch('message-sent');
    }

    public function typing(Presence $presence): void
    {
        if ($this->conversation && Auth::user()->can('post', $this->conversation)) {
            $presence->typing($this->conversation->id, Auth::id());
        }
        $this->skipRender();
    }

    public function removeUpload(int $index): void
    {
        unset($this->uploads[$index]);
        $this->uploads = array_values($this->uploads);
    }

    public function startReply(int $id): void
    {
        $this->replyTo = $this->message($id)->id;
        $this->js('$nextTick(() => document.getElementById("msg-composer")?.focus())');
    }

    public function cancelReply(): void
    {
        $this->replyTo = null;
    }

    public function clearReference(): void
    {
        $this->reset('reference', 'share');
    }

    public function loadOlder(): void
    {
        $this->limit = min(500, $this->limit + 40);
    }

    // ── Message actions ────────────────────────────────────────────────────

    public function startEdit(int $id): void
    {
        $message = $this->message($id);
        $this->authorize('update', $message);
        $this->editingId = $message->id;
        $this->editBody = $message->body;
    }

    public function saveEdit(EditMessage $action): void
    {
        $action->handle(Auth::user(), $this->message((int) $this->editingId), $this->editBody);
        $this->reset('editingId', 'editBody');
        unset($this->messages);
    }

    public function cancelEdit(): void
    {
        $this->reset('editingId', 'editBody');
    }

    public function confirmDelete(int $id): void
    {
        $message = $this->message($id);
        $this->authorize('delete', $message);
        $this->deletingId = $message->id;
        Flux::modal('msg-delete')->show();
    }

    public function delete(DeleteMessage $action): void
    {
        $action->handle(Auth::user(), $this->message((int) $this->deletingId));
        $this->deletingId = null;
        Flux::modal('msg-delete')->close();
        unset($this->messages);
        Flux::toast(__('Message deleted.'), variant: 'success');
    }

    public function react(int $id, string $emoji, ToggleReaction $action): void
    {
        $action->handle(Auth::user(), $this->message($id), $emoji);
        unset($this->messages);
    }

    public function pin(int $id, TogglePin $action): void
    {
        $pinned = $action->handle(Auth::user(), $this->message($id));
        unset($this->messages);
        Flux::toast($pinned ? __('Message pinned.') : __('Message unpinned.'), variant: 'success');
    }

    public function startReport(int $id): void
    {
        $message = $this->message($id);
        $this->authorize('report', $message);
        $this->reportingId = $message->id;
        $this->reset('reportReason', 'reportDetails');
        $this->resetErrorBag();
        Flux::modal('msg-report')->show();
    }

    public function report(ReportMessage $action): void
    {
        $action->handle(Auth::user(), $this->message((int) $this->reportingId), $this->reportReason, $this->reportDetails ?: null);
        $this->reportingId = null;
        Flux::modal('msg-report')->close();
        Flux::toast(__('Thank you. The message was sent to the moderators.'), variant: 'success');
    }

    public function showHistory(int $id): void
    {
        $message = $this->message($id);
        $this->authorize('view', $message);
        $this->historyId = $message->id;
        Flux::modal('msg-history')->show();
    }

    // ── Conversation actions ───────────────────────────────────────────────

    public function toggleState(string $flag, UpdateConversationState $action, ?int $id = null): void
    {
        $conversation = $id ? Conversation::findOrFail($id) : $this->requireConversation();
        $on = $action->toggle(Auth::user(), $conversation, $flag);
        unset($this->conversations);

        Flux::toast(match ($flag) {
            'mute' => $on ? __('Conversation muted.') : __('Notifications turned back on.'),
            'archive' => $on ? __('Conversation archived.') : __('Conversation restored.'),
            default => $on ? __('Conversation pinned.') : __('Conversation unpinned.'),
        }, variant: 'success');
    }

    public function openContact(int $userId, OpenDirectConversation $action): void
    {
        $this->resetErrorBag('recipient');
        $conversation = $action->handle(Auth::user(), User::findOrFail($userId));
        Flux::modal('msg-new')->close();
        $this->redirectRoute('messages.index', array_filter(['conversation' => $conversation->id, 'share' => $this->share ?: null]), navigate: true);
    }

    public function openChannelForm(?string $scope = null): void
    {
        $this->resetErrorBag();
        $this->channelScope = $scope;

        if ($scope === null) {
            $channel = $this->requireConversation();
            $this->authorize('manage', $channel);
            $this->channelName = (string) $channel->name;
            $this->channelTopic = (string) $channel->topic;
            $this->channelKind = $channel->kind?->value ?? 'custom';
        } else {
            $this->reset('channelName', 'channelTopic');
            $this->channelKind = ChannelKind::Custom->value;
        }

        Flux::modal('msg-channel')->show();
    }

    public function saveChannel(SaveChannel $action): void
    {
        $input = ['name' => $this->channelName, 'topic' => $this->channelTopic ?: null, 'kind' => $this->channelKind];

        if ($this->channelScope === null) {
            $action->update(Auth::user(), $this->requireConversation(), $input);
            Flux::modal('msg-channel')->close();
            unset($this->conversation, $this->conversations);
            Flux::toast(__('Channel updated.'), variant: 'success');

            return;
        }

        [$type, $id] = explode(':', $this->channelScope) + [null, null];
        $channel = $action->create(Auth::user(), ConversationType::from((string) $type), (int) $id, $input);
        Flux::modal('msg-channel')->close();
        $this->redirectRoute('messages.index', ['conversation' => $channel->id], navigate: true);
    }

    public function archiveChannel(ArchiveChannel $action): void
    {
        $channel = $this->requireConversation();
        $action->handle(Auth::user(), $channel, ! $channel->isArchived());
        unset($this->conversation, $this->conversations);
        Flux::toast($channel->fresh()->isArchived() ? __('Channel archived.') : __('Channel reopened.'), variant: 'success');
    }

    // ── Rendering ──────────────────────────────────────────────────────────

    public function render(Presence $presence, CommunicationAccess $access, ChannelDirectory $channels, MessageSubjects $subjects, CommunicationSettings $settings): View
    {
        $user = Auth::user();
        $presence->touch($user->id);
        $conversation = $this->conversation;

        if ($this->conversationId && ! $conversation) {
            // Access was lost while the page was open (membership or mentorship changed).
            $this->conversationId = null;
        }

        $messages = $this->messages;
        $audience = $conversation ? $channels->audience($conversation) : collect();
        $states = $conversation ? ConversationParticipant::where('conversation_id', $conversation->id)->get(['user_id', 'last_read_message_id', 'muted_at', 'archived_at', 'pinned_at']) : collect();

        if ($conversation && $messages->isNotEmpty()) {
            app(UpdateConversationState::class)->markRead($user, $conversation);
        }

        $myLast = $messages->where('user_id', $user->id)->last();
        $seenBy = $myLast ? $states->filter(fn ($s) => $s->user_id !== $user->id && (int) $s->last_read_message_id >= $myLast->id && $audience->contains('id', $s->user_id))->count() : 0;
        $typing = $conversation ? $audience->whereIn('id', $presence->typingUsers($conversation->id, $user->id))->pluck('name')->all() : [];
        $counterpart = $conversation?->counterpart($user);

        return view('livewire.messages.workspace', [
            'conversation' => $conversation,
            'conversations' => $this->conversations,
            'messages' => $messages,
            'hasOlder' => $conversation && $messages->count() >= $this->limit,
            'myState' => $states->firstWhere('user_id', $user->id),
            'canPost' => $conversation && $user->can('post', $conversation),
            'canManage' => $conversation && $user->can('manage', $conversation),
            'canArchive' => $conversation && $user->can('archive', $conversation),
            'audience' => $audience,
            'online' => $counterpart && $presence->isOnline($counterpart->id),
            'counterpart' => $counterpart,
            'seenBy' => $seenBy,
            'myLastId' => $myLast?->id,
            'typing' => $typing,
            'replyingTo' => $this->replyTo ? $messages->firstWhere('id', $this->replyTo) ?? Message::with('author:id,name')->find($this->replyTo) : null,
            'referenceChip' => $this->referenceChip($user, $subjects),
            'subjects' => $subjects,
            'emojis' => MessageReaction::EMOJIS,
            'contacts' => $this->contactResults($access),
            'creatableScopes' => $this->creatableScopes($user, $access),
            'shareables' => $conversation && $user->can('post', $conversation) ? $this->shareables($user, $conversation) : [],
            'reasons' => ReportReason::cases(),
            'channelKinds' => ChannelKind::creatable(),
            'history' => $this->historyId ? Message::with('revisions')->find($this->historyId) : null,
            'maxFiles' => $settings->attachmentMaxFiles(),
            'maxKb' => $settings->attachmentMaxKb(),
            'maxLength' => $settings->maxLength(),
            'editWindow' => $settings->editWindowMinutes(),
            'pollSeconds' => (int) config('communication.realtime.thread_poll_seconds'),
            'sidebarPollSeconds' => (int) config('communication.realtime.sidebar_poll_seconds'),
            'pinned' => $conversation ? Message::where('conversation_id', $conversation->id)->whereNotNull('pinned_at')->whereNull('deleted_at')->with('author:id,name')->latest('pinned_at')->limit(20)->get() : collect(),
        ])->title($conversation ? $conversation->title($user) : __('Messages'));
    }

    protected function requireConversation(): Conversation
    {
        $conversation = $this->conversation;
        abort_if($conversation === null, 403);

        return $conversation;
    }

    protected function message(int $id): Message
    {
        $conversation = $this->requireConversation();

        return Message::where('conversation_id', $conversation->id)->with('conversation')->findOrFail($id);
    }

    /** @return array{icon: string, label: string, title: string}|null */
    protected function referenceChip(User $user, MessageSubjects $subjects): ?array
    {
        if ($this->reference === '') {
            return null;
        }

        try {
            $model = $subjects->resolve($user, $this->reference);
        } catch (ValidationException) {
            $this->reference = '';

            return null;
        }

        $probe = (new Message)->setRelation('subject', $model);

        return $subjects->present($user, $probe);
    }

    /** @return Collection<int, User> */
    protected function contactResults(CommunicationAccess $access): Collection
    {
        $term = trim($this->contactSearch);
        $like = '%'.addcslashes($term, '\\%_').'%';

        return $access->contacts(Auth::user())
            ->when($term !== '', fn ($q) => $q->where(fn ($q) => $q->where('name', 'like', $like)->orWhere('username', 'like', $like)))
            ->with('roles:id,name')->orderBy('name')->limit(20)->get(['id', 'name', 'username']);
    }

    /**
     * Projects and cohorts where the user may open a channel.
     *
     * @return list<array{scope: string, label: string}>
     */
    protected function creatableScopes(User $user, CommunicationAccess $access): array
    {
        $scopes = [];

        foreach ($user->projects()->get(['projects.id', 'projects.name']) as $project) {
            if ($access->canCreateChannel($user, ConversationType::Project, $project->id)) {
                $scopes[] = ['scope' => 'project:'.$project->id, 'label' => __('Project: :name', ['name' => $project->name])];
            }
        }

        foreach (Cohort::whereIn('id', $access->cohortIds($user))->orderBy('name')->get(['id', 'name']) as $cohort) {
            if ($access->canCreateChannel($user, ConversationType::Cohort, $cohort->id)) {
                $scopes[] = ['scope' => 'cohort:'.$cohort->id, 'label' => __('Cohort: :name', ['name' => $cohort->name])];
            }
        }

        return $scopes;
    }

    /**
     * Records the user may reference in this conversation, grouped by type.
     *
     * @return array<string, list<array{key: string, title: string}>>
     */
    protected function shareables(User $user, Conversation $conversation): array
    {
        $tasks = Task::query()
            ->when($conversation->type === ConversationType::Project,
                fn ($q) => $q->where('project_id', $conversation->project_id),
                fn ($q) => $q->whereIn('project_id', $user->projects()->select('projects.id')))
            ->latest('id')->limit(25)->get(['id', 'title']);

        $meetings = Meeting::involving($user)->where('status', '!=', MeetingStatus::Cancelled->value)->latest('starts_at')->limit(15)->get(['id', 'title']);

        $actions = MeetingActionItem::where(fn ($q) => $q->where('assignee_id', $user->id)
            ->orWhereHas('meeting', fn ($m) => $m->where('organizer_id', $user->id)))
            ->whereHas('meeting.report', fn ($q) => $q->where('status', 'published'))
            ->latest('id')->limit(15)->get(['id', 'title']);

        $plans = DevelopmentPlan::where(fn ($q) => $q->where(fn ($q) => $q->where('mentee_id', $user->id)->where('status', '!=', PlanStatus::Draft->value))
            ->orWhereIn('mentee_id', $user->mentorMentorships()->active()->select('mentee_id')))
            ->latest('id')->limit(15)->get(['id', 'title']);

        return array_filter([
            __('Tasks') => $tasks->map(fn ($t) => ['key' => 'task:'.$t->id, 'title' => $t->title])->all(),
            __('Meetings and reports') => $meetings->map(fn ($m) => ['key' => 'meeting:'.$m->id, 'title' => $m->title])->all(),
            __('Follow-up actions') => $actions->map(fn ($a) => ['key' => 'action_item:'.$a->id, 'title' => $a->title])->all(),
            __('Development plans') => $plans->map(fn ($p) => ['key' => 'plan:'.$p->id, 'title' => $p->title])->all(),
        ]);
    }
}
