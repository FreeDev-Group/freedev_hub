<?php

namespace App\Models;

use Database\Factories\EvaluationTemplateFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['name', 'description', 'is_default', 'archived_at', 'created_by'])]
class EvaluationTemplate extends Model
{
    /** @use HasFactory<EvaluationTemplateFactory> */
    use HasFactory;

    /**
     * Default criteria and weights (percent) of the programme.
     */
    public const DEFAULT_CRITERIA = [
        'Technical skills' => 20,
        'Work and code quality' => 15,
        'Problem-solving' => 15,
        'Autonomy and initiative' => 10,
        'Deadline management' => 10,
        'Communication' => 10,
        'Teamwork' => 10,
        'Discipline and commitment' => 5,
        'Documentation' => 5,
    ];

    protected function casts(): array
    {
        return [
            'is_default' => 'boolean',
            'archived_at' => 'datetime',
        ];
    }

    /** @return HasMany<EvaluationCriterion, $this> */
    public function criteria(): HasMany
    {
        return $this->hasMany(EvaluationCriterion::class)->orderBy('position')->orderBy('id');
    }

    /** @return HasMany<ProjectEvaluation, $this> */
    public function evaluations(): HasMany
    {
        return $this->hasMany(ProjectEvaluation::class);
    }

    public function isArchived(): bool
    {
        return $this->archived_at !== null;
    }

    /** @param  Builder<EvaluationTemplate>  $query */
    public function scopeAvailable(Builder $query): void
    {
        $query->whereNull('archived_at');
    }
}
