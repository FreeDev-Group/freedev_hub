<?php

namespace App\Actions\Meetings;

use App\Enums\ActionItemStatus;
use App\Models\MeetingActionItem;
use App\Models\User;
use Illuminate\Validation\ValidationException;

class UpdateActionItemStatus
{
    public function handle(User $actor, MeetingActionItem $item, ActionItemStatus $status): MeetingActionItem
    {
        if ($status === ActionItemStatus::Cancelled && $actor->id !== $item->meeting->organizer_id) {
            throw ValidationException::withMessages(['status' => __('Only the organizer can cancel a follow-up action.')]);
        }

        $item->update([
            'status' => $status,
            'completed_at' => $status === ActionItemStatus::Completed ? ($item->completed_at ?? now()) : null,
        ]);

        return $item;
    }
}
