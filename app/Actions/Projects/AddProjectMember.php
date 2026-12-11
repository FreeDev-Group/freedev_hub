<?php

namespace App\Actions\Projects;

use App\Enums\ProjectRole;
use App\Enums\Role;
use App\Models\Project;
use App\Models\ProjectMember;
use App\Models\User;
use App\Services\Notifier;
use Illuminate\Validation\ValidationException;

class AddProjectMember
{
    public function handle(User $actor, Project $project, User $user, ProjectRole $role): ProjectMember
    {
        if ($project->isClosed()) {
            throw ValidationException::withMessages(['member_id' => __('Members cannot change once the project is closed.')]);
        }

        $expected = $role === ProjectRole::Lead ? Role::Mentor : Role::Mentee;

        if (! $user->is_active || ! $user->hasRoleEnum($expected)) {
            throw ValidationException::withMessages([
                'member_id' => $role === ProjectRole::Lead ? __('Lead mentors must be active mentors.') : __('Members must be active mentees.'),
            ]);
        }

        if ($project->memberships()->where('user_id', $user->id)->exists()) {
            throw ValidationException::withMessages(['member_id' => __(':name is already a member of this project.', ['name' => $user->name])]);
        }

        $membership = $project->memberships()->create(['user_id' => $user->id, 'role' => $role, 'added_by' => $actor->id]);

        app(Notifier::class)->projectMembershipChanged($project, $user, $role, true, $actor, $membership->id);

        return $membership;
    }
}
