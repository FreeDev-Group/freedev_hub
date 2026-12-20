<?php

namespace App\Models;

use App\Enums\EvaluationStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Baseline assessment written by the mentee's active mentor. Published assessments are final
 * and kept as history; the first published one is the mentee's baseline.
 */
#[Fillable(['mentee_id', 'assessor_id', 'status', 'assessed_on', 'learning_objectives', 'summary', 'recommendations', 'evidence_url', 'published_at'])]
class InitialAssessment extends Model
{
    protected function casts(): array
    {
        return [
            'status' => EvaluationStatus::class,
            'assessed_on' => 'date',
            'published_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function mentee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'mentee_id');
    }

    /** @return BelongsTo<User, $this> */
    public function assessor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assessor_id');
    }

    /** @return HasMany<InitialAssessmentScore, $this> */
    public function scores(): HasMany
    {
        return $this->hasMany(InitialAssessmentScore::class)->orderBy('position')->orderBy('id');
    }

    public function isPublished(): bool
    {
        return $this->status === EvaluationStatus::Published;
    }

    /** @param Builder<InitialAssessment> $query */
    public function scopePublished(Builder $query): void
    {
        $query->where('status', EvaluationStatus::Published);
    }
}
