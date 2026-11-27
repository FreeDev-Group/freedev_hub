<?php

namespace App\Policies;

use App\Models\DevelopmentGoal;
use App\Models\User;

class DevelopmentGoalPolicy
{
    public function update(User $actor, DevelopmentGoal $goal): bool
    {
        return (new UserPolicy)->manageGoals($actor, $goal->mentee);
    }
}
