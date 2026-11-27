<?php

namespace App\Policies;

use App\Enums\Permission;
use App\Models\ProjectEvaluation;
use App\Models\User;

class ProjectEvaluationPolicy
{
    /**
     * Lead mentors and administrators see every evaluation. Once published, it is
     * also visible to whoever may view the mentee's progress card (the mentee and
     * their active mentor).
     */
    public function view(User $actor, ProjectEvaluation $evaluation): bool
    {
        return $actor->can('evaluate', $evaluation->project)
            || $actor->can(Permission::ViewAllProjects->value)
            || ($evaluation->isPublished() && $actor->can('viewMenteeProfile', $evaluation->mentee));
    }

    public function update(User $actor, ProjectEvaluation $evaluation): bool
    {
        return ! $evaluation->isPublished()
            && ! $evaluation->project->isClosed()
            && $actor->can('evaluate', $evaluation->project);
    }
}
