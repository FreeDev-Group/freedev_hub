<?php

namespace App\Policies;

use App\Enums\Permission;
use App\Enums\Role;
use App\Models\User;
use App\Models\WeeklyReport;

class WeeklyReportPolicy
{
    public function create(User $actor): bool
    {
        return $actor->hasRoleEnum(Role::Mentee) && $actor->can(Permission::SubmitWork->value);
    }

    /**
     * Feedback comes from the mentee's active mentor; mentees never review their own reports.
     */
    public function review(User $actor, WeeklyReport $report): bool
    {
        return $actor->isNot($report->mentee)
            && $actor->can(Permission::ManageMentees->value)
            && $actor->isMentorOf($report->mentee);
    }
}
