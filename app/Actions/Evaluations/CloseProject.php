<?php

namespace App\Actions\Evaluations;

use App\Enums\ProjectRole;
use App\Enums\ProjectStatus;
use App\Models\Project;
use App\Models\User;
use App\Services\Notifier;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Pedagogical closure of a completed project. Requires a published evaluation
 * for every participating mentee. Idempotent.
 */
class CloseProject
{
    public function handle(User $actor, Project $project): Project
    {
        return DB::transaction(function () use ($actor, $project) {
            $project = Project::whereKey($project->id)->lockForUpdate()->firstOrFail();

            if ($project->isClosed()) {
                return $project;
            }

            if ($project->status !== ProjectStatus::Completed) {
                throw ValidationException::withMessages(['closure' => __('Mark the project as completed before closing it.')]);
            }

            $missing = $project->memberships()
                ->where('role', ProjectRole::Member)
                ->whereNotIn('user_id', $project->evaluations()->published()->select('mentee_id'))
                ->count();

            if ($missing > 0) {
                throw ValidationException::withMessages(['closure' => trans_choice(
                    ':count mentee still needs a published evaluation.|:count mentees still need a published evaluation.',
                    $missing,
                )]);
            }

            $project->forceFill(['closed_at' => now(), 'closed_by' => $actor->id])->save();

            app(Notifier::class)->projectClosed($project, $actor);

            return $project;
        });
    }
}
