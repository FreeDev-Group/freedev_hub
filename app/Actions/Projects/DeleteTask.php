<?php

namespace App\Actions\Projects;

use App\Enums\WorkStatus;
use App\Models\Task;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class DeleteTask
{
    public function handle(Task $task): void
    {
        // Work that entered review keeps its traceability.
        if (! in_array($task->status, [WorkStatus::Assigned, WorkStatus::InProgress], true)) {
            throw ValidationException::withMessages(['task' => __('Tasks that entered review cannot be deleted.')]);
        }

        DB::transaction(function () use ($task) {
            $task->attachments->each->delete();
            $task->delete();
        });
    }
}
