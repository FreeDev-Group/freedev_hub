<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['message_id', 'user_id', 'emoji', 'created_at'])]
class MessageReaction extends Model
{
    public const UPDATED_AT = null;

    /** Fixed palette: arbitrary text is never accepted as a reaction. */
    public const EMOJIS = ['👍', '❤️', '🎉', '😄', '🤔', '👀', '🚀', '✅'];

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
