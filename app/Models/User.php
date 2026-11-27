<?php

namespace App\Models;

use App\Enums\NotificationType;
use App\Enums\Role;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Str;
use Laravel\Fortify\TwoFactorAuthenticatable;
use Spatie\Permission\Traits\HasRoles;

#[Fillable(['name', 'email', 'password', 'locale', 'is_active', 'cohort_id'])]
#[Hidden(['password', 'remember_token', 'two_factor_secret', 'two_factor_recovery_codes'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, HasRoles, Notifiable, TwoFactorAuthenticatable;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'is_active' => 'boolean',
            'two_factor_confirmed_at' => 'datetime',
            'notification_preferences' => 'array',
        ];
    }

    /**
     * The highest-precedence role held by the user.
     */
    public function primaryRole(): ?Role
    {
        $names = $this->getRoleNames();

        foreach (Role::byPrecedence() as $role) {
            if ($names->contains($role->value)) {
                return $role;
            }
        }

        return null;
    }

    public function hasRoleEnum(Role $role): bool
    {
        return $this->hasRole($role->value);
    }

    public function initials(): string
    {
        return Str::of($this->name)
            ->explode(' ')
            ->filter()
            ->take(2)
            ->map(fn (string $word) => Str::upper(Str::substr($word, 0, 1)))
            ->implode('');
    }

    /**
     * @param  Builder<User>  $query
     */
    public function scopeActive(Builder $query): void
    {
        $query->where('is_active', true);
    }

    /** @return BelongsTo<Cohort, $this> */
    public function cohort(): BelongsTo
    {
        return $this->belongsTo(Cohort::class);
    }

    /**
     * Assignments where the user is the mentee, including ended ones.
     *
     * @return HasMany<Mentorship, $this>
     */
    public function menteeMentorships(): HasMany
    {
        return $this->hasMany(Mentorship::class, 'mentee_id');
    }

    /**
     * Assignments where the user is the mentor, including ended ones.
     *
     * @return HasMany<Mentorship, $this>
     */
    public function mentorMentorships(): HasMany
    {
        return $this->hasMany(Mentorship::class, 'mentor_id');
    }

    /** @return HasOne<Mentorship, $this> */
    public function activeMentorship(): HasOne
    {
        return $this->hasOne(Mentorship::class, 'mentee_id')->whereNull('ended_at');
    }

    /** @return HasMany<DevelopmentGoal, $this> */
    public function developmentGoals(): HasMany
    {
        return $this->hasMany(DevelopmentGoal::class, 'mentee_id');
    }

    /** @return HasMany<WeeklyReport, $this> */
    public function weeklyReports(): HasMany
    {
        return $this->hasMany(WeeklyReport::class, 'mentee_id');
    }

    /**
     * Whether this user currently mentors the given mentee.
     */
    public function isMentorOf(User $mentee): bool
    {
        return $this->mentorMentorships()->active()->where('mentee_id', $mentee->id)->exists();
    }

    /** @return HasMany<SkillAssessment, $this> */
    public function skillAssessments(): HasMany
    {
        return $this->hasMany(SkillAssessment::class, 'mentee_id');
    }

    /** @return HasMany<TrainingAssignment, $this> */
    public function trainingAssignments(): HasMany
    {
        return $this->hasMany(TrainingAssignment::class, 'mentee_id');
    }

    /** @return BelongsToMany<Project, $this> */
    public function projects(): BelongsToMany
    {
        return $this->belongsToMany(Project::class, 'project_members')->withPivot('role')->withTimestamps();
    }

    /** @return BelongsToMany<Task, $this> */
    public function assignedTasks(): BelongsToMany
    {
        return $this->belongsToMany(Task::class, 'task_assignments')->withTimestamps();
    }

    /** @return HasOne<GitHubAccount, $this> */
    public function githubAccount(): HasOne
    {
        return $this->hasOne(GitHubAccount::class);
    }

    /**
     * Project evaluations received as a mentee.
     *
     * @return HasMany<ProjectEvaluation, $this>
     */
    public function projectEvaluations(): HasMany
    {
        return $this->hasMany(ProjectEvaluation::class, 'mentee_id');
    }

    /**
     * In-app notifications are on and e-mail is off unless the user changed it.
     */
    public function wantsNotification(NotificationType $type, string $channel): bool
    {
        return (bool) ($this->notification_preferences[$type->value][$channel] ?? $channel === 'database');
    }

    public function hasConfirmedTwoFactor(): bool
    {
        return $this->two_factor_secret !== null && $this->two_factor_confirmed_at !== null;
    }
}
