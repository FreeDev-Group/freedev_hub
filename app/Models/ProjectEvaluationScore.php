<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['project_evaluation_id', 'evaluation_criterion_id', 'criterion_name', 'weight', 'position', 'score', 'comment'])]
class ProjectEvaluationScore extends Model
{
    protected function casts(): array
    {
        return ['weight' => 'integer', 'position' => 'integer', 'score' => 'integer'];
    }

    /** @return BelongsTo<ProjectEvaluation, $this> */
    public function evaluation(): BelongsTo
    {
        return $this->belongsTo(ProjectEvaluation::class, 'project_evaluation_id');
    }
}
