<?php

namespace App\Actions\Projects;

use App\Enums\WorkStatus;
use App\Models\Task;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Moves a task on the board. Only Assigned <-> In progress (and reordering) are
 * allowed here; review states are reached through submissions and mentor reviews.
 */
class MoveTask
{
    public const MOVABLE = [WorkStatus::Assigned, WorkStatus::InProgress];

    public function handle(Task $task, WorkStatus $status, int $position): void
    {
        if (! in_array($task->status, self::MOVABLE, true) || ! in_array($status, self::MOVABLE, true)) {
            throw ValidationException::withMessages(['task' => __('This task can only change status through the review workflow.')]);
        }

        DB::transaction(function () use ($task, $status, $position) {
            $siblings = Task::where('project_id', $task->project_id)
                ->where('status', $status)
                ->whereKeyNot($task->id)
                ->orderBy('position')
                ->lockForUpdate()
                ->pluck('id')
                ->all();

            array_splice($siblings, max(0, min($position, count($siblings))), 0, [$task->id]);

            foreach ($siblings as $index => $id) {
                Task::whereKey($id)->update(['position' => $index + 1]);
            }

            $task->forceFill([
                'status' => $status,
                'started_at' => $status === WorkStatus::InProgress ? ($task->started_at ?? now()) : $task->started_at,
            ])->save();
        });
    }
}
