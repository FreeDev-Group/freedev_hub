<?php

namespace App\Policies;

use App\Enums\Permission;
use App\Enums\Role;
use App\Models\User;

/**
 * Mentor-managed mentee accounts. Deliberately separate from UserPolicy: mentors get
 * neither ManageUsers nor ManageMentorships, only the narrow CreateMentees permission,
 * and act only on mentees they currently mentor.
 */
class MenteeAccountPolicy
{
    /**
     * Create and invite a mentee who is automatically assigned to the acting mentor.
     */
    public function create(User $actor): bool
    {
        return $actor->is_active
            && $actor->hasRoleEnum(Role::Mentor)
            && $actor->can(Permission::CreateMentees->value);
    }

    /**
     * Resend the invitation of an own mentee who has not activated the account yet.
     */
    public function resendInvitation(User $actor, User $mentee): bool
    {
        return $this->create($actor)
            && $actor->isNot($mentee)
            && $mentee->is_active
            && $mentee->isPendingActivation()
            && $mentee->hasRoleEnum(Role::Mentee)
            && $actor->isMentorOf($mentee);
    }
}
