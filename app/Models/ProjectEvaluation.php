<?php

namespace App\Models;

use App\Enums\EvaluationStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'project_id', 'mentee_id', 'evaluation_template_id', 'template_name', 'status', 'final_score',
    'strengths', 'weaknesses', 'recommendations', 'created_by', 'published_by', 'published_at',
])]
class ProjectEvaluation extends Model
{
    protected function casts(): array
    {
        return [
            'status' => EvaluationStatus::class,
            'final_score' => 'decimal:2',
            'published_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Project, $this> */
    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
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
    public function publisher(): BelongsTo
    {
        return $this->belongsTo(User::class, 'published_by');
    }

    /** @return HasMany<ProjectEvaluationScore, $this> */
    public function scores(): HasMany
    {
        return $this->hasMany(ProjectEvaluationScore::class)->orderBy('position')->orderBy('id');
    }

    public function isPublished(): bool
    {
        return $this->status === EvaluationStatus::Published;
    }

    /** @param  Builder<ProjectEvaluation>  $query */
    public function scopePublished(Builder $query): void
    {
        $query->where('status', EvaluationStatus::Published);
    }

    /**
     * Final score = SUM(score * weight / 10), out of 100. Null until every criterion is scored.
     *
     * @param  iterable<array{score: int|string|null, weight: int}>  $scores
     */
    public static function computeScore(iterable $scores): ?float
    {
        $total = 0.0;

        foreach ($scores as $row) {
            if ($row['score'] === null || $row['score'] === '') {
                return null;
            }
            $total += (int) $row['score'] * $row['weight'] / 10;
        }

        return round($total, 2);
    }
}
