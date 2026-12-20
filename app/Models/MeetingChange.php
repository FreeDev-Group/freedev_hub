<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Meeting history entry: created, updated, rescheduled, cancelled or completed. */
#[Fillable(['meeting_id', 'user_id', 'kind', 'previous_starts_at', 'previous_ends_at', 'reason', 'created_at'])]
class MeetingChange extends Model
{
    public const UPDATED_AT = null;

    protected function casts(): array
    {
        return ['previous_starts_at' => 'datetime', 'previous_ends_at' => 'datetime', 'created_at' => 'datetime'];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
