<?php

namespace App\Policies;

use App\Models\MeetingAttachment;
use App\Models\User;

class MeetingAttachmentPolicy
{
    public function view(User $actor, MeetingAttachment $attachment): bool
    {
        $attachment->loadMissing('report.meeting');

        return $actor->can('viewReport', $attachment->report->meeting);
    }
}
