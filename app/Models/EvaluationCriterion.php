<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['evaluation_template_id', 'name', 'description', 'weight', 'position'])]
class EvaluationCriterion extends Model
{
    protected $table = 'evaluation_criteria';

    protected function casts(): array
    {
        return ['weight' => 'integer', 'position' => 'integer'];
    }

    /** @return BelongsTo<EvaluationTemplate, $this> */
    public function template(): BelongsTo
    {
        return $this->belongsTo(EvaluationTemplate::class, 'evaluation_template_id');
    }
}
