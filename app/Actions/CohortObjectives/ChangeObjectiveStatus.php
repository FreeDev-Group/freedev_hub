<?php

namespace App\Actions\CohortObjectives;

use App\Enums\ObjectiveStatus;
use App\Models\CohortObjective;
use App\Models\User;
use App\Services\Notifications\MentorshipNotifications;
use App\Services\System\AuditLogger;
use Illuminate\Validation\ValidationException;

/** Achieved (responsible mentors or administrators) or cancelled (administrators); both are final. */
class ChangeObjectiveStatus
{
    public function handle(User $actor, CohortObjective $objective, ObjectiveStatus $to): CohortObjective
    {
        if ($objective->status === $to) {
            return $objective;
        }
        if ($objective->status !== ObjectiveStatus::Active || $to === ObjectiveStatus::Active) {
            throw ValidationException::withMessages(['status' => __('Only active objectives can be achieved or cancelled.')]);
        }

        $objective->update([
            'status' => $to,
            'completed_at' => $to === ObjectiveStatus::Achieved ? now() : null,
            'completed_by' => $to === ObjectiveStatus::Achieved ? $actor->id : null,
        ]);
        app(AuditLogger::class)->record('cohort_objective.'.$to->value, $objective, [], $actor);

        if ($to === ObjectiveStatus::Achieved) {
            app(MentorshipNotifications::class)->cohortObjectiveAchieved($objective, $actor);
        }

        return $objective;
    }
}
