<?php

namespace App\Actions\Communication;

use App\Models\Conversation;
use App\Models\User;
use App\Services\Communication\CommunicationAccess;
use App\Services\System\AuditLogger;
use Illuminate\Support\Facades\Gate;

/** Archived channels stay readable by their members but accept no new messages. */
class ArchiveChannel
{
    public function __construct(protected CommunicationAccess $access, protected AuditLogger $audit) {}

    public function handle(User $actor, Conversation $channel, bool $archive): void
    {
        Gate::forUser($actor)->authorize('archive', $channel);

        if ($archive === $channel->isArchived()) {
            return;
        }

        $channel->forceFill(['archived_at' => $archive ? now() : null, 'archived_by' => $archive ? $actor->id : null])->save();

        $this->audit->record($archive ? 'communication.channel_archived' : 'communication.channel_reopened', $channel, [
            'type' => $channel->type->value, 'name' => $channel->name,
            'project_id' => $channel->project_id, 'cohort_id' => $channel->cohort_id,
        ], $actor);
    }
}
