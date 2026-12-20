<?php

namespace App\Policies;

use App\Enums\Permission;
use App\Models\CohortObjective;
use App\Models\User;
use App\Services\Mentorship\MentorshipScope;

class CohortObjectivePolicy
{
    public function viewAny(User $actor): bool
    {
        return $actor->can(Permission::MonitorMentorship->value) || $actor->can(Permission::ManageMentees->value);
    }

    /** Administrators: every cohort. Mentors: their own cohort, their mentees' cohorts, objectives they are responsible for. */
    public function view(User $actor, CohortObjective $objective): bool
    {
        if ($actor->can(Permission::MonitorMentorship->value)) {
            return true;
        }

        return $actor->can(Permission::ManageMentees->value)
            && app(MentorshipScope::class)->cohortIds($actor)->contains($objective->cohort_id);
    }

    public function create(User $actor): bool
    {
        return $actor->can(Permission::ManageCohortObjectives->value);
    }

    public function update(User $actor, CohortObjective $objective): bool
    {
        return $actor->can(Permission::ManageCohortObjectives->value);
    }

    /** Responsible mentors (still authorized for the cohort) or administrators. */
    public function achieve(User $actor, CohortObjective $objective): bool
    {
        if ($actor->can(Permission::ManageCohortObjectives->value)) {
            return true;
        }

        return $this->view($actor, $objective) && $objective->mentors()->whereKey($actor->id)->exists();
    }
}
