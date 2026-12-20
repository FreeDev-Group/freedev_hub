<?php

namespace App\Policies;

use App\Enums\Permission;
use App\Models\EngagementAlert;
use App\Models\User;

class EngagementAlertPolicy
{
    /** The mentee's active mentor follows up; monitoring administrators can too. Never the mentee. */
    public function handle(User $actor, EngagementAlert $alert): bool
    {
        $alert->loadMissing('mentee');

        return $actor->id !== $alert->mentee_id
            && ($actor->can(Permission::MonitorMentorship->value)
                || ($actor->can(Permission::ManageMentees->value) && $actor->isMentorOf($alert->mentee)));
    }
}
