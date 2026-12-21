<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Previous text of an edited message, visible to whoever may read the message. */
#[Fillable(['message_id', 'user_id', 'body', 'created_at'])]
class MessageRevision extends Model
{
    public const UPDATED_AT = null;

    /** @return BelongsTo<Message, $this> */
    public function message(): BelongsTo
    {
        return $this->belongsTo(Message::class);
    }
}
