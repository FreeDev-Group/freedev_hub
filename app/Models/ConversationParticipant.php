<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Per-user conversation state: read pointer (read receipts, unread counters), mute, archive, pin. */
#[Fillable(['conversation_id', 'user_id', 'last_read_message_id', 'last_read_at', 'muted_at', 'archived_at', 'pinned_at'])]
class ConversationParticipant extends Model
{
    protected function casts(): array
    {
        return [
            'last_read_at' => 'datetime',
            'muted_at' => 'datetime',
            'archived_at' => 'datetime',
            'pinned_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Conversation, $this> */
    public function conversation(): BelongsTo
    {
        return $this->belongsTo(Conversation::class);
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
