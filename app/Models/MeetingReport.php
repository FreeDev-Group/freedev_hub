<?php

namespace App\Models;

use App\Enums\EvaluationStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Shared meeting report. Private mentor notes are never part of it (MeetingPrivateNote).
 */
#[Fillable(['meeting_id', 'author_id', 'status', 'summary', 'challenges', 'progress_observations', 'mentor_feedback', 'decisions', 'recommendations', 'published_at'])]
class MeetingReport extends Model
{
    protected function casts(): array
    {
        return ['status' => EvaluationStatus::class, 'published_at' => 'datetime'];
    }

    /** @return BelongsTo<Meeting, $this> */
    public function meeting(): BelongsTo
    {
        return $this->belongsTo(Meeting::class);
    }

    /** @return BelongsTo<User, $this> */
    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'author_id');
    }

    /** @return HasMany<MeetingAttachment, $this> */
    public function attachments(): HasMany
    {
        return $this->hasMany(MeetingAttachment::class);
    }

    public function isPublished(): bool
    {
        return $this->status === EvaluationStatus::Published;
    }
}
