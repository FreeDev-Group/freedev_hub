<?php

namespace App\Models;

use Database\Factories\LearningPathFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

#[Fillable(['name', 'description', 'created_by'])]
class LearningPath extends Model
{
    /** @use HasFactory<LearningPathFactory> */
    use HasFactory;

    /** @return BelongsToMany<Training, $this> */
    public function trainings(): BelongsToMany
    {
        return $this->belongsToMany(Training::class, 'learning_path_trainings')
            ->withPivot('position')
            ->orderByPivot('position');
    }
}
