<?php

namespace App\Actions\Projects;

use App\Models\Milestone;
use App\Models\User;
use App\Services\Notifier;

/**
 * Marks a milestone completed (project members are notified) or reopens it.
 */
class ToggleMilestone
{
    public function handle(User $actor, Milestone $milestone): Milestone
    {
        $milestone->update(['completed_at' => $milestone->completed_at ? null : now()]);

        if ($milestone->completed_at) {
            app(Notifier::class)->milestoneCompleted($milestone, $actor);
        }

        return $milestone;
    }
}
