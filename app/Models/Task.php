<?php

namespace App\Models;

use App\Enums\Permission;
use App\Enums\TaskPriority;
use App\Enums\WorkStatus;
use App\Models\Concerns\HasSubmissions;
use App\Models\Contracts\Reviewable;
use Database\Factories\TaskFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['project_id', 'milestone_id', 'title', 'description', 'status', 'priority', 'due_on', 'position', 'blocked_reason', 'blocked_at', 'started_at', 'created_by', 'validated_at', 'validated_by'])]
class Task extends Model implements Reviewable
{
    /** @use HasFactory<TaskFactory> */
    use HasFactory, HasSubmissions;

    protected function casts(): array
    {
        return [
            'status' => WorkStatus::class,
            'priority' => TaskPriority::class,
            'due_on' => 'date',
            'blocked_at' => 'datetime',
            'started_at' => 'datetime',
            'validated_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Project, $this> */
    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    /** @return BelongsTo<Milestone, $this> */
    public function milestone(): BelongsTo
    {
        return $this->belongsTo(Milestone::class);
    }

    /** @return BelongsToMany<User, $this> */
    public function assignees(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'task_assignments')->withPivot('assigned_by')->withTimestamps();
    }

    /** @return BelongsToMany<Skill, $this> */
    public function skills(): BelongsToMany
    {
        return $this->belongsToMany(Skill::class, 'task_skills');
    }

    /** @return HasMany<TaskComment, $this> */
    public function comments(): HasMany
    {
        return $this->hasMany(TaskComment::class);
    }

    /** @return HasMany<TaskAttachment, $this> */
    public function attachments(): HasMany
    {
        return $this->hasMany(TaskAttachment::class);
    }

    /** @return BelongsTo<User, $this> */
    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function isBlocked(): bool
    {
        return $this->blocked_at !== null;
    }

    public function isOverdue(): bool
    {
        return $this->due_on !== null && $this->status !== WorkStatus::Validated && $this->due_on->isBefore(today());
    }

    public function isAssignedTo(User $user): bool
    {
        return $this->assignees->contains('id', $user->id);
    }

    public function reviewTitle(): string
    {
        return $this->title;
    }

    public function reviewContext(): string
    {
        return $this->project->name;
    }

    public function canBeSubmittedBy(User $user): bool
    {
        return $this->isAssignedTo($user);
    }

    /**
     * Lead mentors of the project review its tasks.
     */
    public function canBeReviewedBy(User $user): bool
    {
        return $user->can(Permission::ReviewSubmissions->value) && $this->project->isLead($user);
    }

    public function isVisibleTo(User $user): bool
    {
        return $user->can('view', $this->project);
    }

    public function workspaceUrl(): string
    {
        return route('projects.show', $this->project_id);
    }
}
