<?php

namespace App\Services\Notifications;

use App\Enums\ConversationType;
use App\Enums\NotificationType;
use App\Models\Announcement;
use App\Models\Conversation;
use App\Models\ConversationParticipant;
use App\Models\Message;
use App\Models\User;
use App\Services\Communication\AnnouncementAudiences;
use App\Services\Communication\ChannelDirectory;
use App\Services\Communication\CommunicationAccess;
use App\Services\Communication\ConversationInbox;
use App\Services\Notifier;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Phase 14 events, all through Notifier::send (actor and inactive accounts dropped, access re-checked
 * after commit, recipient's language, idempotent event keys). Messages stay separate from operational
 * notifications: only direct messages, mentions, replies, important announcements and new channels notify.
 *
 * Volume control:
 * - a direct message notifies once per unread streak (the key includes the recipient's read pointer),
 *   so an active conversation produces one notification until the recipient reads it;
 * - muted conversations notify only mentions;
 * - channel messages notify nobody except people mentioned or replied to;
 * - a mentioned person is not also notified of the reply or direct message.
 *
 * Notifications contain a short excerpt only for direct messages, mentions and replies (recipients can
 * read the message anyway); e-mail digests list conversation titles and counts, never content.
 */
class CommunicationNotifications
{
    public function __construct(
        protected Notifier $notifier,
        protected CommunicationAccess $access,
        protected ChannelDirectory $channels,
    ) {}

    protected function url(Conversation $conversation, ?Message $message = null): string
    {
        return route('messages.index', ['conversation' => $conversation->id] + ($message ? ['message' => $message->id] : []));
    }

    protected function excerpt(Message $message): string
    {
        return Str::limit(trim(preg_replace('/\s+/', ' ', strip_tags($message->html))), 140);
    }

    /**
     * @param  list<int>  $mentionedIds
     */
    public function messageSent(Message $message, User $author, array $mentionedIds): void
    {
        $conversation = $message->conversation->loadMissing(['plan.mentee', 'project', 'cohort']);
        $mentioned = $this->mentioned($message, $author, $mentionedIds);
        $can = fn (User $u) => $this->access->canView($u, $conversation);
        $title = fn (User $u) => $conversation->title($u);

        $states = ConversationParticipant::where('conversation_id', $conversation->id)->get()->keyBy('user_id');

        if ($conversation->type === ConversationType::Direct) {
            // Full model: the counterpart relation is loaded with a few columns only (no preferences).
            $recipient = ($other = $conversation->counterpart($author)) ? User::find($other->id) : null;
            if ($recipient && ! $mentioned->contains('id', $recipient->id) && ! $states->get($recipient->id)?->muted_at) {
                $pointer = (int) $states->get($recipient->id)?->last_read_message_id;
                $this->notifier->send($recipient, NotificationType::DirectMessage,
                    fn () => [
                        __('New message from :name', ['name' => $author->name]),
                        $this->excerpt($message),
                        [__('From') => $author->name],
                    ],
                    $this->url($conversation), "conversation:{$conversation->id}", $author,
                    key: "conversation:{$conversation->id}:after:{$pointer}", can: $can, actionRequired: false);
            }

            return;
        }

        $parentAuthor = $message->parent_id ? $message->parent?->author : null;
        if ($parentAuthor && $parentAuthor->isNot($author) && ! $mentioned->contains('id', $parentAuthor->id) && ! $states->get($parentAuthor->id)?->muted_at) {
            $this->notifier->send($parentAuthor, NotificationType::MessageReply,
                fn (User $u) => [
                    __(':name replied to your message', ['name' => $author->name]),
                    __(':name replied in :conversation: “:excerpt”', ['name' => $author->name, 'conversation' => $title($u), 'excerpt' => $this->excerpt($message)]),
                    [__('From') => $author->name, __('Conversation') => $title($u)],
                ],
                $this->url($conversation, $message), "message:{$message->id}", $author,
                key: "message:{$message->id}", can: $can, actionRequired: false);
        }
    }

    /**
     * Notifies people mentioned in a message (also used when an edit adds mentions).
     *
     * @param  list<int>  $mentionedIds
     * @return Collection<int, User>
     */
    public function mentioned(Message $message, User $author, array $mentionedIds): Collection
    {
        if ($mentionedIds === []) {
            return collect();
        }

        $conversation = $message->conversation->loadMissing(['plan.mentee', 'project', 'cohort']);
        $mentioned = User::whereIn('id', $mentionedIds)->get();

        foreach ($mentioned as $user) {
            $this->notifier->send($user, NotificationType::MessageMention,
                fn (User $u) => [
                    __(':name mentioned you', ['name' => $author->name]),
                    __(':name mentioned you in :conversation: “:excerpt”', ['name' => $author->name, 'conversation' => $conversation->title($u), 'excerpt' => $this->excerpt($message)]),
                    [__('From') => $author->name, __('Conversation') => $conversation->title($u)],
                ],
                $this->url($conversation, $message), "message:{$message->id}", $author,
                key: "message:{$message->id}", can: fn (User $u) => $this->access->canView($u, $conversation), actionRequired: false);
        }

        return $mentioned;
    }

    public function channelCreated(Conversation $channel, User $actor): void
    {
        $this->notifier->send($this->channels->audience($channel), NotificationType::ChannelCreated,
            fn () => [
                __('New channel: :name', ['name' => $channel->name]),
                __(':name opened the channel “:channel” in :scope.', ['name' => $actor->name, 'channel' => $channel->name, 'scope' => $channel->scopeLabel()]),
                [__('Channel') => $channel->name, __('In') => $channel->scopeLabel()],
            ],
            $this->url($channel), "conversation:{$channel->id}", $actor,
            key: "conversation:{$channel->id}",
            can: fn (User $u) => $this->access->canView($u, $channel));
    }

    /**
     * Important and critical announcements, once per recipient. The audience is resolved at
     * publication time.
     */
    public function announcementPublished(Announcement $announcement, AnnouncementAudiences $audiences): void
    {
        $this->notifier->send($audiences->recipients($announcement), NotificationType::Announcement,
            fn () => [
                $announcement->title,
                Str::limit(trim(preg_replace('/\s+/', ' ', strip_tags($announcement->html))), 200),
                [__('Priority') => $announcement->priority->label()],
                ['label' => $announcement->priority->label(), 'tone' => $announcement->priority->value === 'critical' ? 'danger' : 'warning'],
            ],
            route('announcements.index', ['announcement' => $announcement->id]), "announcement:{$announcement->id}",
            $announcement->author,
            key: "announcement:{$announcement->id}",
            can: fn (User $u) => $u->can('view', $announcement),
            actionRequired: $announcement->requires_acknowledgement);
    }

    /**
     * Daily e-mail digest (only for users who enabled it): conversation titles and unread counts.
     */
    public function digest(User $user, ConversationInbox $inbox): bool
    {
        $unread = $inbox->unreadSummary($user);

        if ($unread->isEmpty()) {
            return false;
        }

        $details = $unread->mapWithKeys(fn (Conversation $c) => [
            $c->title($user).($c->scopeLabel() && ! $c->isDirect() ? ' · '.$c->scopeLabel() : '') => trans_choice(':count unread message|:count unread messages', (int) $c->unread_count, ['count' => (int) $c->unread_count]),
        ])->all();

        $this->notifier->send($user, NotificationType::MessageDigest,
            fn () => [
                trans_choice(':count conversation has unread messages|:count conversations have unread messages', $unread->count(), ['count' => $unread->count()]),
                __('Here is a summary of your unread conversations. Open FreeDev Hub to read and reply.'),
                $details,
            ],
            route('messages.index', ['filter' => 'unread']), null, null,
            key: 'digest:'.now()->toDateString(), actionRequired: false);

        return true;
    }

    /** @return Collection<int, User> */
    public function digestRecipients(): Collection
    {
        return User::active()
            ->where('notification_preferences', 'like', '%"'.NotificationType::MessageDigest->value.'":{%"mail":true%')
            ->get()
            ->filter(fn (User $u) => $this->access->canMessage($u) && $u->wantsNotification(NotificationType::MessageDigest, 'mail'));
    }
}
