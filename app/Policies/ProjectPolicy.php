<?php

namespace App\Policies;

use App\Enums\Permission;
use App\Enums\Role;
use App\Models\Project;
use App\Models\User;

class ProjectPolicy
{
    public function viewAny(User $actor): bool
    {
        return $actor->can(Permission::ViewProjects->value);
    }

    /**
     * Members see their projects; administrators monitor every project (read-only).
     */
    public function view(User $actor, Project $project): bool
    {
        return $actor->can(Permission::ViewAllProjects->value)
            || ($actor->can(Permission::ViewProjects->value) && $project->isMember($actor));
    }

    public function create(User $actor): bool
    {
        return $actor->can(Permission::AssignWork->value);
    }

    /**
     * Settings, members, milestones and tasks are managed by lead mentors.
     */
    public function manage(User $actor, Project $project): bool
    {
        return $actor->hasRoleEnum(Role::Mentor)
            && $actor->can(Permission::AssignWork->value)
            && $project->isLead($actor);
    }

    /**
     * Lead mentors evaluate participating mentees and close the project.
     */
    public function evaluate(User $actor, Project $project): bool
    {
        return $actor->hasRoleEnum(Role::Mentor)
            && $actor->can(Permission::EvaluateMentees->value)
            && $project->isLead($actor);
    }
}
