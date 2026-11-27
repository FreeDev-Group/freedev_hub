<?php

namespace App\Support;

use App\Enums\ProjectRole;
use App\Models\Submission;
use App\Models\Task;
use App\Models\TrainingAssignment;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

/**
 * Submissions a mentor is authorized to review (mirrors Reviewable::canBeReviewedBy).
 */
class ReviewQueue
{
    /**
     * @return Builder<Submission>
     */
    public static function pendingFor(User $reviewer): Builder
    {
        $menteeIds = $reviewer->mentorMentorships()->active()->pluck('mentee_id');

        return Submission::query()
            ->pending()
            ->where('submitted_by', '!=', $reviewer->id)
            ->where(fn (Builder $q) => $q
                ->whereHasMorph('submittable', [Task::class], fn (Builder $t) => $t
                    ->whereHas('project.memberships', fn ($m) => $m->where('user_id', $reviewer->id)->where('role', ProjectRole::Lead)))
                ->orWhereHasMorph('submittable', [TrainingAssignment::class], fn (Builder $a) => $a->whereIn('mentee_id', $menteeIds)));
    }
}
