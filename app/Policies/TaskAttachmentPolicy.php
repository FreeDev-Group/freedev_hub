<?php

namespace App\Policies;

use App\Models\TaskAttachment;
use App\Models\User;

class TaskAttachmentPolicy
{
    public function view(User $actor, TaskAttachment $attachment): bool
    {
        return (new TaskPolicy)->view($actor, $attachment->task);
    }

    public function delete(User $actor, TaskAttachment $attachment): bool
    {
        return $actor->id === $attachment->user_id
            || (new TaskPolicy)->update($actor, $attachment->task);
    }
}
