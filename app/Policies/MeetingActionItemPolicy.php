<?php

namespace App\Policies;

use App\Models\MeetingActionItem;
use App\Models\User;

class MeetingActionItemPolicy
{
    /** The assignee follows up on the item; the organizer manages it. */
    public function updateStatus(User $actor, MeetingActionItem $item): bool
    {
        $item->loadMissing('meeting');

        return ($actor->id === $item->assignee_id && $actor->can('viewReport', $item->meeting))
            || $actor->id === $item->meeting->organizer_id;
    }

    public function update(User $actor, MeetingActionItem $item): bool
    {
        $item->loadMissing('meeting');

        return $actor->can('writeReport', $item->meeting);
    }
}
