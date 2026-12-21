<?php

namespace App\Policies;

use App\Models\MessageAttachment;
use App\Models\User;
use App\Services\Communication\CommunicationAccess;

class MessageAttachmentPolicy
{
    public function __construct(protected CommunicationAccess $access) {}

    /** Readers of the conversation only; files of deleted messages are gone. */
    public function view(User $actor, MessageAttachment $attachment): bool
    {
        $attachment->loadMissing('message.conversation');

        return ! $attachment->message->isDeleted() && $this->access->canView($actor, $attachment->message->conversation);
    }
}
