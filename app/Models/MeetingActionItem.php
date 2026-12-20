<?php

namespace App\Models;

use App\Enums\ActionItemStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['meeting_id', 'assignee_id', 'created_by', 'title', 'description', 'due_on', 'status', 'completed_at', 'task_id', 'development_goal_id'])]
class MeetingActionItem extends Model
{
    protected function casts(): array
    {
        return ['status' => ActionItemStatus::class, 'due_on' => 'date', 'completed_at' => 'datetime'];
    }

    /** @return BelongsTo<Meeting, $this> */
    public function meeting(): BelongsTo
    {
        return $this->belongsTo(Meeting::class);
    }

    /** @return BelongsTo<User, $this> */
    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assignee_id');
    }

    /** @return BelongsTo<User, $this> */
    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** @return BelongsTo<Task, $this> */
    public function task(): BelongsTo
    {
        return $this->belongsTo(Task::class);
    }

    /** @return BelongsTo<DevelopmentGoal, $this> */
    public function goal(): BelongsTo
    {
        return $this->belongsTo(DevelopmentGoal::class, 'development_goal_id');
    }

    public function isOverdue(): bool
    {
        return $this->status->isOpen() && $this->due_on !== null && $this->due_on->isPast() && ! $this->due_on->isToday();
    }

    /** @param Builder<MeetingActionItem> $query */
    public function scopeOpen(Builder $query): void
    {
        $query->whereIn('status', ActionItemStatus::open());
    }
}
