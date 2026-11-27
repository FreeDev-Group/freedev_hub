<?php

namespace App\Policies;

use App\Enums\Permission;
use App\Models\Mentorship;
use App\Models\User;

class MentorshipPolicy
{
    public function viewAny(User $actor): bool
    {
        return $actor->can(Permission::ManageMentorships->value);
    }

    public function create(User $actor): bool
    {
        return $actor->can(Permission::ManageMentorships->value);
    }

    public function end(User $actor, Mentorship $mentorship): bool
    {
        return $actor->can(Permission::ManageMentorships->value);
    }
}
