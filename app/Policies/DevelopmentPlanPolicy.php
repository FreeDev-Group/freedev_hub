<?php

namespace App\Policies;

use App\Enums\Permission;
use App\Enums\PlanStatus;
use App\Enums\Role;
use App\Models\DevelopmentPlan;
use App\Models\User;

class DevelopmentPlanPolicy
{
    public function viewAny(User $actor): bool
    {
        return $actor->can(Permission::MonitorMentorship->value)
            || $actor->can(Permission::ManageMentees->value)
            || $actor->hasRoleEnum(Role::Mentee);
    }

    /** Mentees see their own shared plans (not drafts); the active mentor and monitoring administrators all. */
    public function view(User $actor, DevelopmentPlan $plan): bool
    {
        if ($actor->id === $plan->mentee_id) {
            return $plan->status !== PlanStatus::Draft;
        }

        return $actor->can(Permission::MonitorMentorship->value) || $this->mentors($actor, $plan);
    }

    /** Only the mentee's active mentor creates plans (former mentors lose access on reassignment). */
    public function create(User $actor, User $mentee): bool
    {
        return $actor->isNot($mentee) && $mentee->hasRoleEnum(Role::Mentee) && $actor->can('manageGoals', $mentee);
    }

    public function update(User $actor, DevelopmentPlan $plan): bool
    {
        return $plan->status->isEditable() && $this->mentors($actor, $plan);
    }

    public function changeStatus(User $actor, DevelopmentPlan $plan): bool
    {
        return $plan->status !== PlanStatus::Archived && $this->mentors($actor, $plan);
    }

    /** Feedback from the mentee on a shared plan; recommendations from the active mentor. */
    public function comment(User $actor, DevelopmentPlan $plan): bool
    {
        if ($plan->status === PlanStatus::Archived) {
            return false;
        }

        return $actor->id === $plan->mentee_id ? $plan->status !== PlanStatus::Draft : $this->mentors($actor, $plan);
    }

    protected function mentors(User $actor, DevelopmentPlan $plan): bool
    {
        $plan->loadMissing('mentee');

        return $actor->id !== $plan->mentee_id && $actor->can('manageGoals', $plan->mentee);
    }
}
