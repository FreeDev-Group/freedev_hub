<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One per mentee. Completed only by mentor approval; completion never validates competencies.
 */
#[Fillable(['mentee_id', 'requires_github', 'started_at', 'due_on', 'completed_at', 'completed_by', 'approval_note', 'backfilled'])]
class MenteeOnboarding extends Model
{
    protected function casts(): array
    {
        return [
            'requires_github' => 'boolean',
            'started_at' => 'datetime',
            'due_on' => 'date',
            'completed_at' => 'datetime',
            'backfilled' => 'boolean',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function mentee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'mentee_id');
    }

    /** @return BelongsTo<User, $this> */
    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'completed_by');
    }

    /** @return HasMany<OnboardingStepCompletion, $this> */
    public function completions(): HasMany
    {
        return $this->hasMany(OnboardingStepCompletion::class);
    }

    public function isCompleted(): bool
    {
        return $this->completed_at !== null;
    }

    public function isDelayed(): bool
    {
        return ! $this->isCompleted() && $this->due_on !== null && $this->due_on->isPast() && ! $this->due_on->isToday();
    }

    /** Onboardings tracked since Phase 11 (backfilled accounts predate the checklist). @param Builder<MenteeOnboarding> $query */
    public function scopeTracked(Builder $query): void
    {
        $query->where('backfilled', false);
    }

    /** @param Builder<MenteeOnboarding> $query */
    public function scopeInProgress(Builder $query): void
    {
        $query->whereNull('completed_at');
    }
}
