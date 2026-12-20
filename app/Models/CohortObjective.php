<?php

namespace App\Models;

use App\Enums\ObjectiveStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['cohort_id', 'created_by', 'title', 'description', 'expected_achievements', 'status', 'due_on', 'completed_at', 'completed_by'])]
class CohortObjective extends Model
{
    protected function casts(): array
    {
        return ['status' => ObjectiveStatus::class, 'due_on' => 'date', 'completed_at' => 'datetime'];
    }

    /** @return BelongsTo<Cohort, $this> */
    public function cohort(): BelongsTo
    {
        return $this->belongsTo(Cohort::class);
    }

    /** @return BelongsTo<User, $this> */
    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** @return HasMany<CohortObjectiveItem, $this> */
    public function items(): HasMany
    {
        return $this->hasMany(CohortObjectiveItem::class)->orderBy('id');
    }

    /** Responsible mentors. @return BelongsToMany<User, $this> */
    public function mentors(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'cohort_objective_mentor')->withTimestamps();
    }

    public function isOverdue(): bool
    {
        return $this->status === ObjectiveStatus::Active && $this->due_on !== null && $this->due_on->isPast() && ! $this->due_on->isToday();
    }
}
