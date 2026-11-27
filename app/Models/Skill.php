<?php

namespace App\Models;

use Database\Factories\SkillFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['skill_category_id', 'name', 'description', 'archived_at'])]
class Skill extends Model
{
    /** @use HasFactory<SkillFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return ['archived_at' => 'datetime'];
    }

    /** @return BelongsTo<SkillCategory, $this> */
    public function category(): BelongsTo
    {
        return $this->belongsTo(SkillCategory::class, 'skill_category_id');
    }

    /** @return HasMany<SkillAssessment, $this> */
    public function assessments(): HasMany
    {
        return $this->hasMany(SkillAssessment::class);
    }

    /** @return BelongsToMany<Training, $this> */
    public function trainings(): BelongsToMany
    {
        return $this->belongsToMany(Training::class, 'training_skills');
    }

    public function isArchived(): bool
    {
        return $this->archived_at !== null;
    }

    /** @param Builder<Skill> $query */
    public function scopeAvailable(Builder $query): void
    {
        $query->whereNull('archived_at');
    }
}
