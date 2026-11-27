<?php

namespace App\Policies;

use App\Enums\Permission;
use App\Models\User;

class TrainingPolicy
{
    public function viewAny(User $actor): bool
    {
        return $actor->can(Permission::ViewTrainingCatalog->value);
    }

    /**
     * Catalog and learning path management.
     */
    public function manage(User $actor): bool
    {
        return $actor->can(Permission::ManageTrainings->value);
    }
}
