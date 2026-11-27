<?php

namespace App\Models;

use App\Enums\SubmissionStatus;
use App\Models\Contracts\Reviewable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\MorphTo;

#[Fillable(['submittable_type', 'submittable_id', 'submitted_by', 'note', 'status', 'submitted_at'])]
class Submission extends Model
{
    protected function casts(): array
    {
        return [
            'status' => SubmissionStatus::class,
            'submitted_at' => 'datetime',
        ];
    }

    /** @return MorphTo<Model&Reviewable, $this> */
    public function submittable(): MorphTo
    {
        return $this->morphTo();
    }

    /** @return BelongsTo<User, $this> */
    public function submitter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'submitted_by');
    }

    /** @return HasMany<SubmissionEvidence, $this> */
    public function evidences(): HasMany
    {
        return $this->hasMany(SubmissionEvidence::class);
    }

    /** @return HasOne<Review, $this> */
    public function review(): HasOne
    {
        return $this->hasOne(Review::class);
    }

    public function isPending(): bool
    {
        return $this->status === SubmissionStatus::Pending;
    }

    /** @param Builder<Submission> $query */
    public function scopePending(Builder $query): void
    {
        $query->where('status', SubmissionStatus::Pending);
    }
}
