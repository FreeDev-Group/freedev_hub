<?php

namespace App\Actions\Communication;

use App\Models\Message;
use App\Models\User;
use App\Services\System\AuditLogger;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;

/**
 * Clears the content, revisions, reactions, mentions and files of a message; the row stays so replies
 * and reports keep their context ("message deleted"). Removal by someone other than the author
 * (channel manager or moderator) is audited without the content.
 */
class DeleteMessage
{
    public function __construct(protected AuditLogger $audit) {}

    public function handle(User $actor, Message $message, bool $authorized = false, ?string $reason = null): void
    {
        if (! $authorized) {
            Gate::forUser($actor)->authorize('delete', $message);
        }

        $paths = DB::transaction(function () use ($actor, $message, $reason) {
            $attachments = $message->attachments()->get();
            $message->attachments()->delete();
            $message->revisions()->delete();
            $message->reactions()->delete();
            $message->mentions()->delete();

            $message->forceFill([
                'body' => '', 'html' => '', 'references' => null, 'subject_type' => null, 'subject_id' => null,
                'pinned_at' => null, 'pinned_by' => null, 'deleted_at' => now(), 'deleted_by' => $actor->id,
            ])->save();

            if ($message->user_id !== $actor->id) {
                $this->audit->record('communication.message_removed', $message, array_filter([
                    'conversation_id' => $message->conversation_id, 'author_id' => $message->user_id, 'reason' => $reason,
                ]), $actor);
            }

            return $attachments->map(fn ($a) => [$a->disk, $a->path]);
        });

        DB::afterCommit(fn () => $paths->each(fn ($p) => Storage::disk($p[0])->delete($p[1])));
    }
}
