<?php

namespace App\Models;

use App\Enums\CompetencyLevel;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['initial_assessment_id', 'assessment_criterion_id', 'skill_id', 'criterion_name', 'level', 'comment', 'position'])]
class InitialAssessmentScore extends Model
{
    protected function casts(): array
    {
        return ['level' => CompetencyLevel::class];
    }

    /** @return BelongsTo<InitialAssessment, $this> */
    public function assessment(): BelongsTo
    {
        return $this->belongsTo(InitialAssessment::class, 'initial_assessment_id');
    }

    /** @return BelongsTo<Skill, $this> */
    public function skill(): BelongsTo
    {
        return $this->belongsTo(Skill::class);
    }
}
