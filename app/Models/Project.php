<?php

namespace App\Models;

use App\Enums\ProjectRole;
use App\Enums\ProjectStatus;
use Database\Factories\ProjectFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['name', 'description', 'status', 'starts_on', 'due_on', 'created_by'])]
class Project extends Model
{
    /** @use HasFactory<ProjectFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return [
            'status' => ProjectStatus::class,
            'starts_on' => 'date',
            'due_on' => 'date',
            'closed_at' => 'datetime',
        ];
    }

    /** @return HasMany<ProjectMember, $this> */
    public function memberships(): HasMany
    {
        return $this->hasMany(ProjectMember::class);
    }

    /** @return BelongsToMany<User, $this> */
    public function members(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'project_members')->withPivot('role')->withTimestamps();
    }

    /** @return BelongsToMany<User, $this> */
    public function leads(): BelongsToMany
    {
        return $this->members()->wherePivot('role', ProjectRole::Lead->value);
    }

    /** @return BelongsToMany<User, $this> */
    public function mentees(): BelongsToMany
    {
        return $this->members()->wherePivot('role', ProjectRole::Member->value);
    }

    /** @return HasMany<Milestone, $this> */
    public function milestones(): HasMany
    {
        return $this->hasMany(Milestone::class);
    }

    /** @return HasMany<Task, $this> */
    public function tasks(): HasMany
    {
        return $this->hasMany(Task::class);
    }

    /** @return HasMany<Repository, $this> */
    public function repositories(): HasMany
    {
        return $this->hasMany(Repository::class);
    }

    /** @return BelongsTo<User, $this> */
    public function closer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'closed_by');
    }

    /** @return HasMany<ProjectEvaluation, $this> */
    public function evaluations(): HasMany
    {
        return $this->hasMany(ProjectEvaluation::class);
    }

    /**
     * Pedagogically closed: every mentee evaluated; evaluations and membership are frozen.
     */
    public function isClosed(): bool
    {
        return $this->closed_at !== null;
    }

    /**
     * Mentee evaluations are written once the project is completed.
     */
    public function isOpenForEvaluation(): bool
    {
        return $this->status === ProjectStatus::Completed && ! $this->isClosed();
    }

    public function roleOf(User $user): ?ProjectRole
    {
        $role = $this->memberships->firstWhere('user_id', $user->id)?->role
            ?? $this->memberships()->where('user_id', $user->id)->value('role');

        return $role instanceof ProjectRole ? $role : ProjectRole::tryFrom((string) $role);
    }

    public function isLead(User $user): bool
    {
        return $this->roleOf($user) === ProjectRole::Lead;
    }

    public function isMember(User $user): bool
    {
        return $this->roleOf($user) !== null;
    }

    /**
     * Projects the user belongs to.
     *
     * @param  Builder<Project>  $query
     */
    public function scopeForMember(Builder $query, User $user): void
    {
        $query->whereHas('memberships', fn ($q) => $q->where('user_id', $user->id));
    }
}
