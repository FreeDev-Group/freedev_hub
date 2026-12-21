<?php

namespace App\Actions\Communication;

use App\Models\Conversation;
use App\Models\ConversationParticipant;
use App\Models\Message;
use App\Models\User;
use Illuminate\Support\Facades\Gate;
use InvalidArgumentException;

/** Personal state: read pointer (read receipts), mute, archive, pin. Never visible to moderators. */
class UpdateConversationState
{
    public function markRead(User $user, Conversation $conversation): void
    {
        $last = Message::where('conversation_id', $conversation->id)->max('id');
        $state = ConversationParticipant::firstOrCreate(['conversation_id' => $conversation->id, 'user_id' => $user->id]);

        if ($last && (int) $state->last_read_message_id < $last) {
            $state->forceFill(['last_read_message_id' => $last, 'last_read_at' => now()])->save();
        }
    }

    public function toggle(User $user, Conversation $conversation, string $flag): bool
    {
        Gate::forUser($user)->authorize('view', $conversation);

        $column = match ($flag) {
            'mute' => 'muted_at',
            'archive' => 'archived_at',
            'pin' => 'pinned_at',
            default => throw new InvalidArgumentException($flag),
        };

        $state = ConversationParticipant::firstOrCreate(['conversation_id' => $conversation->id, 'user_id' => $user->id]);
        $on = $state->{$column} === null;
        $state->forceFill([$column => $on ? now() : null])->save();

        return $on;
    }
}
