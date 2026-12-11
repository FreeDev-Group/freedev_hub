<?php

namespace App\Actions\Projects;

use App\Models\Task;
use App\Models\User;
use App\Services\Notifier;
use Illuminate\Support\Facades\Validator;

class SetTaskBlocker
{
    /**
     * Pass null to clear the blocker.
     */
    public function handle(Task $task, ?string $reason, ?User $actor = null): void
    {
        $wasBlocked = $task->isBlocked();

        if ($reason === null) {
            $task->update(['blocked_reason' => null, 'blocked_at' => null]);

            if ($wasBlocked) {
                app(Notifier::class)->taskBlockerChanged($task, false, $actor);
            }

            return;
        }

        Validator::make(['blocked_reason' => $reason], [
            'blocked_reason' => ['required', 'string', 'max:2000'],
        ])->validate();

        $task->update(['blocked_reason' => $reason, 'blocked_at' => $task->blocked_at ?? now()]);

        // Editing the reason of a task that is already blocked notifies no one again.
        if (! $wasBlocked) {
            app(Notifier::class)->taskBlockerChanged($task, true, $actor);
        }
    }
}
