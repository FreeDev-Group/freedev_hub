<?php

namespace App\Policies;

use App\Enums\Permission;
use App\Models\User;

class EvaluationTemplatePolicy
{
    public function manage(User $actor): bool
    {
        return $actor->can(Permission::ManageEvaluationTemplates->value);
    }
}
