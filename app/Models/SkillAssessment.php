<?php

namespace App\Models;

use App\Enums\CompetencyLevel;
use Database\Factories\SkillAssessmentFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['mentee_id', 'skill_id', 'assessor_id', 'level', 'comment', 'evidence_url', 'initial_assessment_id', 'assessed_at'])]
class SkillAssessment extends Model
{
    /** @use HasFactory<SkillAssessmentFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return [
            'level' => CompetencyLevel::class,
            'assessed_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function mentee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'mentee_id');
    }

    /** @return BelongsTo<Skill, $this> */
    public function skill(): BelongsTo
    {
        return $this->belongsTo(Skill::class);
    }

    /** @return BelongsTo<User, $this> */
    public function assessor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assessor_id');
    }
}
