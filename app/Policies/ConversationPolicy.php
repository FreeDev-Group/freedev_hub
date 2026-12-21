<?php

namespace App\Policies;

use App\Models\Conversation;
use App\Models\User;
use App\Services\Communication\CommunicationAccess;

/** Thin wrapper over CommunicationAccess so Blade and components can use @can / authorize(). */
class ConversationPolicy
{
    public function __construct(protected CommunicationAccess $access) {}

    public function viewAny(User $actor): bool
    {
        return $this->access->canMessage($actor);
    }

    public function view(User $actor, Conversation $conversation): bool
    {
        return $this->access->canView($actor, $conversation);
    }

    public function post(User $actor, Conversation $conversation): bool
    {
        return $this->access->canPost($actor, $conversation);
    }

    public function manage(User $actor, Conversation $conversation): bool
    {
        return $this->access->canManage($actor, $conversation);
    }

    /** Archiving or reopening organizational channels: moderators, or managers for custom channels. */
    public function archive(User $actor, Conversation $conversation): bool
    {
        if (! $conversation->type->isChannel()) {
            return false;
        }

        return $this->access->isModerator($actor) || (! $conversation->is_default && $this->access->canManage($actor, $conversation));
    }

    public function moderate(User $actor): bool
    {
        return $this->access->isModerator($actor);
    }
}
