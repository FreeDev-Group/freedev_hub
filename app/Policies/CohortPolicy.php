<?php

namespace App\Policies;

use App\Enums\Permission;
use App\Models\Cohort;
use App\Models\User;

class CohortPolicy
{
    public function viewAny(User $actor): bool
    {
        return $actor->can(Permission::ManageCohorts->value);
    }

    public function view(User $actor, Cohort $cohort): bool
    {
        return $actor->can(Permission::ManageCohorts->value);
    }

    public function create(User $actor): bool
    {
        return $actor->can(Permission::ManageCohorts->value);
    }

    public function update(User $actor, Cohort $cohort): bool
    {
        return $actor->can(Permission::ManageCohorts->value);
    }

    public function delete(User $actor, Cohort $cohort): bool
    {
        return $actor->can(Permission::ManageCohorts->value);
    }
}
