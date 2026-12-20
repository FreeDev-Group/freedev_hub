<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Configurable initial assessment criterion, optionally tied to a catalog skill.
 */
#[Fillable(['name', 'description', 'skill_id', 'position', 'archived_at'])]
class AssessmentCriterion extends Model
{
    protected $table = 'assessment_criteria';

    protected function casts(): array
    {
        return ['archived_at' => 'datetime'];
    }

    /** @return BelongsTo<Skill, $this> */
    public function skill(): BelongsTo
    {
        return $this->belongsTo(Skill::class);
    }

    /** @param Builder<AssessmentCriterion> $query */
    public function scopeAvailable(Builder $query): void
    {
        $query->whereNull('archived_at');
    }
}
