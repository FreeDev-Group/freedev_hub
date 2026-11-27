<?php

namespace App\Models;

use App\Enums\TrainingType;
use Database\Factories\TrainingFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['title', 'description', 'type', 'resource_url', 'estimated_hours', 'created_by', 'archived_at'])]
class Training extends Model
{
    /** @use HasFactory<TrainingFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return [
            'type' => TrainingType::class,
            'archived_at' => 'datetime',
        ];
    }

    /** @return BelongsToMany<Skill, $this> */
    public function skills(): BelongsToMany
    {
        return $this->belongsToMany(Skill::class, 'training_skills');
    }

    /** @return HasMany<TrainingAssignment, $this> */
    public function assignments(): HasMany
    {
        return $this->hasMany(TrainingAssignment::class);
    }

    /** @return BelongsTo<User, $this> */
    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function isArchived(): bool
    {
        return $this->archived_at !== null;
    }

    /** @param Builder<Training> $query */
    public function scopeAvailable(Builder $query): void
    {
        $query->whereNull('archived_at');
    }
}
