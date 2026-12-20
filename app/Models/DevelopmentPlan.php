<?php

namespace App\Models;

use App\Enums\PlanStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'mentee_id', 'created_by', 'initial_assessment_id', 'title', 'description', 'status',
    'short_term_objectives', 'long_term_objectives', 'success_criteria', 'recommendations',
    'starts_on', 'target_on', 'activated_at', 'completed_at', 'completed_by', 'closing_note', 'archived_at',
])]
class DevelopmentPlan extends Model
{
    protected function casts(): array
    {
        return [
            'status' => PlanStatus::class,
            'starts_on' => 'date',
            'target_on' => 'date',
            'activated_at' => 'datetime',
            'completed_at' => 'datetime',
            'archived_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function mentee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'mentee_id');
    }

    /** @return BelongsTo<User, $this> */
    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** @return BelongsTo<User, $this> */
    public function closer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'completed_by');
    }

    /** @return BelongsTo<InitialAssessment, $this> */
    public function initialAssessment(): BelongsTo
    {
        return $this->belongsTo(InitialAssessment::class);
    }

    /** @return HasMany<DevelopmentPlanItem, $this> */
    public function items(): HasMany
    {
        return $this->hasMany(DevelopmentPlanItem::class)->orderBy('position')->orderBy('id');
    }

    /** @return HasMany<DevelopmentPlanNote, $this> */
    public function notes(): HasMany
    {
        return $this->hasMany(DevelopmentPlanNote::class);
    }

    public function isOverdue(): bool
    {
        return $this->target_on !== null && $this->status->isEditable() && $this->status !== PlanStatus::Draft
            && $this->target_on->isPast() && ! $this->target_on->isToday();
    }

    /** Plans a mentee may see (drafts stay with the mentor). @param Builder<DevelopmentPlan> $query */
    public function scopeShared(Builder $query): void
    {
        $query->where('status', '!=', PlanStatus::Draft);
    }
}
