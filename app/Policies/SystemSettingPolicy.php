<?php

namespace App\Policies;

use App\Enums\Permission;
use App\Enums\Role;
use App\Models\User;

/**
 * Technical administration (settings, mail, integrations, features, health, security, audit).
 */
class SystemSettingPolicy
{
    public function manage(User $actor): bool
    {
        return $actor->hasRoleEnum(Role::SuperAdmin) && $actor->can(Permission::ManageSystem->value);
    }
}
