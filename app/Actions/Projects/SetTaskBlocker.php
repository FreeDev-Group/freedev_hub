<?php

namespace App\Actions\Projects;

use App\Models\Task;
use Illuminate\Support\Facades\Validator;

class SetTaskBlocker
{
    /**
     * Pass null to clear the blocker.
     */
    public function handle(Task $task, ?string $reason): void
    {
        if ($reason === null) {
            $task->update(['blocked_reason' => null, 'blocked_at' => null]);

            return;
        }

        Validator::make(['blocked_reason' => $reason], [
            'blocked_reason' => ['required', 'string', 'max:2000'],
        ])->validate();

        $task->update(['blocked_reason' => $reason, 'blocked_at' => $task->blocked_at ?? now()]);
    }
}
