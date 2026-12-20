<?php

namespace App\Policies;

use App\Enums\Permission;
use App\Models\InitialAssessment;
use App\Models\User;

class InitialAssessmentPolicy
{
    /**
     * Published: whoever may see the mentee's profile (mentee, active mentor, administrators).
     * Drafts: the active mentor and monitoring administrators — never the mentee.
     */
    public function view(User $actor, InitialAssessment $assessment): bool
    {
        $assessment->loadMissing('mentee');

        if ($assessment->isPublished()) {
            return $actor->can('viewMenteeProfile', $assessment->mentee);
        }

        return $actor->id !== $assessment->mentee_id
            && ($actor->can(Permission::MonitorMentorship->value) || $this->mentors($actor, $assessment));
    }

    /** The mentee's active mentor (same rule as competency assessments); never the mentee. */
    public function create(User $actor, User $mentee): bool
    {
        return $actor->can('assessCompetencies', $mentee);
    }

    public function update(User $actor, InitialAssessment $assessment): bool
    {
        return ! $assessment->isPublished() && $this->mentors($actor, $assessment);
    }

    public function publish(User $actor, InitialAssessment $assessment): bool
    {
        return $this->update($actor, $assessment);
    }

    protected function mentors(User $actor, InitialAssessment $assessment): bool
    {
        $assessment->loadMissing('mentee');

        return $actor->id !== $assessment->mentee_id && $actor->can('assessCompetencies', $assessment->mentee);
    }
}
