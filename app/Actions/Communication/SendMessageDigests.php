<?php

namespace App\Actions\Communication;

use App\Services\Communication\ConversationInbox;
use App\Services\Notifications\CommunicationNotifications;

/** Daily e-mail digest of unread conversations, for users who opted in (one per day). */
class SendMessageDigests
{
    public function __construct(protected CommunicationNotifications $notifications, protected ConversationInbox $inbox) {}

    public function handle(): int
    {
        return $this->notifications->digestRecipients()
            ->filter(fn ($user) => $this->notifications->digest($user, $this->inbox))
            ->count();
    }
}
