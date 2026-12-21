<?php

namespace App\Policies;

use App\Models\Conversation;
use App\Models\Message;
use App\Models\User;
use App\Services\Communication\CommunicationAccess;
use App\Services\Communication\CommunicationSettings;

class MessagePolicy
{
    public function __construct(protected CommunicationAccess $access, protected CommunicationSettings $settings) {}

    public function view(User $actor, Message $message): bool
    {
        return $this->access->canView($actor, $this->conversation($message));
    }

    /** Authors edit their own messages while they may still post, within the edit window. */
    public function update(User $actor, Message $message): bool
    {
        if ($message->isDeleted() || $message->user_id !== $actor->id || ! $this->access->canPost($actor, $this->conversation($message))) {
            return false;
        }

        $window = $this->settings->editWindowMinutes();

        return $window === 0 || $message->created_at->gt(now()->subMinutes($window));
    }

    /** Authors delete their own messages; channel managers and moderators delete messages in channels. */
    public function delete(User $actor, Message $message): bool
    {
        if ($message->isDeleted() || ! $this->access->canView($actor, $this->conversation($message))) {
            return false;
        }

        return $message->user_id === $actor->id
            || ($this->conversation($message)->type->isChannel() && $this->access->canManage($actor, $this->conversation($message)));
    }

    public function react(User $actor, Message $message): bool
    {
        return ! $message->isDeleted() && $this->access->canPost($actor, $this->conversation($message));
    }

    public function pin(User $actor, Message $message): bool
    {
        return ! $message->isDeleted() && $this->access->canManage($actor, $this->conversation($message));
    }

    /** Anyone who can read a message from someone else may report it. */
    public function report(User $actor, Message $message): bool
    {
        return ! $message->isDeleted() && $message->user_id !== $actor->id && $this->access->canView($actor, $this->conversation($message));
    }

    protected function conversation(Message $message): Conversation
    {
        return $message->loadMissing('conversation')->conversation;
    }
}
