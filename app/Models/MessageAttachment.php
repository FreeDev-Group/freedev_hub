<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Stored on the private disk and served only through MessageAttachmentController (policy-checked). */
#[Fillable(['message_id', 'user_id', 'disk', 'path', 'original_name', 'mime_type', 'size'])]
class MessageAttachment extends Model
{
    public const IMAGE_TYPES = ['image/png', 'image/jpeg', 'image/gif', 'image/webp'];

    /** @return BelongsTo<Message, $this> */
    public function message(): BelongsTo
    {
        return $this->belongsTo(Message::class);
    }

    public function isImage(): bool
    {
        return in_array($this->mime_type, self::IMAGE_TYPES, true);
    }
}
