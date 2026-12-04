<?php

namespace App\Policies;

use App\Enums\Permission;
use App\Models\AiConversation;
use App\Models\User;

/**
 * FreeDev AI conversations are private: only their owner, while allowed to use
 * the assistant, can read or change them. Administrators have no access either.
 */
class AiConversationPolicy
{
    public function create(User $user): bool
    {
        return $user->can(Permission::UseAi->value);
    }

    public function view(User $user, AiConversation $conversation): bool
    {
        return (int) $conversation->user_id === (int) $user->id && $user->can(Permission::UseAi->value);
    }

    public function update(User $user, AiConversation $conversation): bool
    {
        return $this->view($user, $conversation);
    }

    public function delete(User $user, AiConversation $conversation): bool
    {
        return $this->view($user, $conversation);
    }
}
