<?php

namespace App\Models;

use App\Enums\Permission;
use App\Enums\WorkStatus;
use App\Models\Concerns\HasSubmissions;
use App\Models\Contracts\Reviewable;
use Database\Factories\TrainingAssignmentFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['training_id', 'mentee_id', 'assigned_by', 'learning_path_id', 'due_on', 'status', 'started_at', 'validated_at', 'validated_by'])]
class TrainingAssignment extends Model implements Reviewable
{
    /** @use HasFactory<TrainingAssignmentFactory> */
    use HasFactory, HasSubmissions;

    protected function casts(): array
    {
        return [
            'status' => WorkStatus::class,
            'due_on' => 'date',
            'started_at' => 'datetime',
            'validated_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Training, $this> */
    public function training(): BelongsTo
    {
        return $this->belongsTo(Training::class);
    }

    /** @return BelongsTo<User, $this> */
    public function mentee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'mentee_id');
    }

    /** @return BelongsTo<User, $this> */
    public function assigner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_by');
    }

    /** @return BelongsTo<LearningPath, $this> */
    public function learningPath(): BelongsTo
    {
        return $this->belongsTo(LearningPath::class);
    }

    public function isOverdue(): bool
    {
        return $this->due_on !== null
            && $this->status !== WorkStatus::Validated
            && $this->due_on->isBefore(today());
    }

    public function reviewTitle(): string
    {
        return $this->training->title;
    }

    public function reviewContext(): string
    {
        return __('Training');
    }

    public function canBeSubmittedBy(User $user): bool
    {
        return $user->id === $this->mentee_id;
    }

    /**
     * Training is validated by the mentee's active mentor.
     */
    public function canBeReviewedBy(User $user): bool
    {
        return $user->can(Permission::ReviewSubmissions->value) && $user->isMentorOf($this->mentee);
    }

    public function isVisibleTo(User $user): bool
    {
        return $user->id === $this->mentee_id || $user->can('viewMenteeProfile', $this->mentee);
    }

    public function workspaceUrl(): string
    {
        return route('mentees.show', ['mentee' => $this->mentee_id, 'tab' => 'training']);
    }
}
