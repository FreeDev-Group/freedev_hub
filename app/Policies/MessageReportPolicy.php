<?php

namespace App\Policies;

use App\Models\MessageReport;
use App\Models\User;
use App\Services\Communication\CommunicationAccess;

class MessageReportPolicy
{
    public function __construct(protected CommunicationAccess $access) {}

    public function viewAny(User $actor): bool
    {
        return $this->access->isModerator($actor);
    }

    /** Reporters may not resolve reports about messages they wrote or reported themselves. */
    public function resolve(User $actor, MessageReport $report): bool
    {
        $report->loadMissing('message');

        return $this->access->isModerator($actor) && $report->reporter_id !== $actor->id && $report->message->user_id !== $actor->id;
    }
}
