<?php

namespace App\Actions\Training;

use App\Enums\WorkStatus;
use App\Models\TrainingAssignment;

class StartTraining
{
    /**
     * Assigned -> In progress. Idempotent for assignments already started.
     */
    public function handle(TrainingAssignment $assignment): void
    {
        if ($assignment->status !== WorkStatus::Assigned) {
            return;
        }

        $assignment->update(['status' => WorkStatus::InProgress, 'started_at' => now()]);
    }
}
