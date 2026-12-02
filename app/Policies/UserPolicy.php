<?php

namespace App\Policies;

use App\Enums\Permission;
use App\Enums\Role;
use App\Models\User;

class UserPolicy
{
    public function viewAny(User $actor): bool
    {
        return $actor->can(Permission::ManageUsers->value);
    }

    public function create(User $actor): bool
    {
        return $actor->can(Permission::ManageUsers->value);
    }

    /**
     * Super administrator accounts are managed only from System Administration.
     */
    public function update(User $actor, User $user): bool
    {
        return $actor->can(Permission::ManageUsers->value) && ! $user->hasRoleEnum(Role::SuperAdmin);
    }

    /**
     * (Re)send an invitation: organizational accounts that are active and not yet activated.
     */
    public function invite(User $actor, User $user): bool
    {
        return $this->update($actor, $user) && $user->is_active && $user->isPendingActivation();
    }

    public function deactivate(User $actor, User $user): bool
    {
        return $this->update($actor, $user) && $actor->isNot($user);
    }

    /**
     * Mentee profile: the mentee, their active mentor, or an administrator.
     */
    public function viewMenteeProfile(User $actor, User $mentee): bool
    {
        if (! $mentee->hasRoleEnum(Role::Mentee)) {
            return false;
        }

        return $actor->is($mentee)
            || $actor->can(Permission::ManageMentorships->value)
            || ($actor->can(Permission::ManageMentees->value) && $actor->isMentorOf($mentee));
    }

    /**
     * Goals are set by the mentee's active mentor.
     */
    public function manageGoals(User $actor, User $mentee): bool
    {
        return $actor->can(Permission::ManageMentees->value) && $actor->isMentorOf($mentee);
    }

    /**
     * Competency levels are set only by explicit assessment from the active mentor.
     */
    public function assessCompetencies(User $actor, User $mentee): bool
    {
        return $actor->isNot($mentee)
            && $actor->can(Permission::AssessCompetencies->value)
            && $actor->isMentorOf($mentee);
    }

    public function assignTraining(User $actor, User $mentee): bool
    {
        return $actor->can(Permission::AssignWork->value) && $actor->isMentorOf($mentee);
    }
}
