<?php

namespace App\Models;

use App\Enums\GoalStatus;
use Database\Factories\DevelopmentGoalFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['mentee_id', 'created_by', 'title', 'description', 'due_on', 'status', 'achieved_at'])]
class DevelopmentGoal extends Model
{
    /** @use HasFactory<DevelopmentGoalFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return [
            'due_on' => 'date',
            'achieved_at' => 'datetime',
            'status' => GoalStatus::class,
        ];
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

    public function isOverdue(): bool
    {
        return $this->due_on !== null && ! $this->status->isClosed() && $this->due_on->isPast() && ! $this->due_on->isToday();
    }
}
