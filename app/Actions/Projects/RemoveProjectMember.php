<?php

namespace App\Actions\Projects;

use App\Enums\ProjectRole;
use App\Enums\WorkStatus;
use App\Models\ProjectMember;
use App\Models\User;
use App\Services\Notifier;
use Illuminate\Validation\ValidationException;

class RemoveProjectMember
{
    public function handle(ProjectMember $membership, ?User $actor = null): void
    {
        $project = $membership->project;

        if ($project->isClosed()) {
            throw ValidationException::withMessages(['member_id' => __('Members cannot change once the project is closed.')]);
        }

        if ($project->evaluations()->where('mentee_id', $membership->user_id)->exists()) {
            throw ValidationException::withMessages(['member_id' => __('This mentee has an evaluation for the project and cannot be removed.')]);
        }

        if ($membership->role === ProjectRole::Lead && $project->memberships()->where('role', ProjectRole::Lead)->count() <= 1) {
            throw ValidationException::withMessages(['member_id' => __('A project needs at least one lead mentor.')]);
        }

        $hasOpenTasks = $project->tasks()
            ->whereIn('status', WorkStatus::open())
            ->whereHas('assignees', fn ($q) => $q->whereKey($membership->user_id))
            ->exists();

        if ($hasOpenTasks) {
            throw ValidationException::withMessages(['member_id' => __('Reassign this member’s open tasks before removing them.')]);
        }

        $membership->delete();

        if ($actor) {
            app(Notifier::class)->projectMembershipChanged($project, $membership->user()->first(), $membership->role, false, $actor, $membership->id);
        }
    }
}
