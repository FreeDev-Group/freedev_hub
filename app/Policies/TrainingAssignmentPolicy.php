<?php

namespace App\Policies;

use App\Enums\WorkStatus;
use App\Models\TrainingAssignment;
use App\Models\User;

class TrainingAssignmentPolicy
{
    public function start(User $actor, TrainingAssignment $assignment): bool
    {
        return $actor->id === $assignment->mentee_id && $assignment->status === WorkStatus::Assigned;
    }

    public function submit(User $actor, TrainingAssignment $assignment): bool
    {
        return $assignment->canBeSubmittedBy($actor);
    }
}
