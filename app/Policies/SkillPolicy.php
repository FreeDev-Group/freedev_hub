<?php

namespace App\Policies;

use App\Enums\Permission;
use App\Models\User;

class SkillPolicy
{
    public function manage(User $actor): bool
    {
        return $actor->can(Permission::ManageSkills->value);
    }
}
