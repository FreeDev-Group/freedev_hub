<?php

namespace App\Models;

use App\Enums\AccountStatus;
use App\Enums\NotificationType;
use App\Enums\Role;
use Database\Factories\UserFactory;
use Illuminate\Contracts\Translation\HasLocalePreference;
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

#[Fillable(['name', 'username', 'email', 'password', 'locale', 'timezone', 'is_active', 'cohort_id'])]
#[Hidden(['password', 'remember_token', 'two_factor_secret', 'two_factor_recovery_codes'])]
class User extends Authenticatable implements HasLocalePreference
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, HasRoles, Notifiable, TwoFactorAuthenticatable;

    /**
     * Every account gets a unique @username for message mentions (Phase 14), derived from its name.
     */
    protected static function booted(): void
    {
        static::creating(function (User $user) {
            $user->username ??= self::uniqueUsername($user->name, $user->email);
        });
    }

    public static function uniqueUsername(?string $name, ?string $email = null): string
    {
        $slug = fn (?string $value) => Str::of((string) $value)->ascii()->lower()->replaceMatches('/[^a-z0-9]+/', '.')->trim('.')->limit(30, '')->value();
        $base = $slug($name) ?: $slug(Str::before((string) $email, '@')) ?: 'user';
        $candidate = $base;

        for ($i = 2; static::where('username', $candidate)->exists(); $i++) {
            $candidate = $base.$i;
        }

        return $candidate;
    }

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
            'activated_at' => 'datetime',
            'invitation_sent_at' => 'datetime',
            'invitation_expires_at' => 'datetime',
            'invitation_failed_at' => 'datetime',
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

    /**
     * Accounts are pending until the invited person chooses a password; deactivation takes precedence.
     */
    public function accountStatus(): AccountStatus
    {
        return match (true) {
            ! $this->is_active => AccountStatus::Deactivated,
            $this->activated_at !== null => AccountStatus::Active,
            $this->invitation_failed_at !== null => AccountStatus::DeliveryFailed,
            $this->invitation_expires_at?->isPast() ?? false => AccountStatus::InvitationExpired,
            default => AccountStatus::Pending,
        };
    }

    public function isPendingActivation(): bool
    {
        return $this->activated_at === null;
    }

    /**
     * Same rules as accountStatus(), as a query.
     *
     * @param  Builder<User>  $query
     */
    public function scopeWithAccountStatus(Builder $query, AccountStatus $status): void
    {
        $pending = fn (Builder $q) => $q->where('is_active', true)->whereNull('activated_at');

        match ($status) {
            AccountStatus::Deactivated => $query->where('is_active', false),
            AccountStatus::Active => $query->where('is_active', true)->whereNotNull('activated_at'),
            AccountStatus::DeliveryFailed => $query->where($pending)->whereNotNull('invitation_failed_at'),
            AccountStatus::InvitationExpired => $query->where($pending)->whereNull('invitation_failed_at')
                ->where('invitation_expires_at', '<', now()),
            AccountStatus::Pending => $query->where($pending)->whereNull('invitation_failed_at')
                ->where(fn ($q) => $q->whereNull('invitation_expires_at')->orWhere('invitation_expires_at', '>=', now())),
        };
    }

    /**
     * Accounts awaiting activation use their invitation, never "Forgot password?" (silently ignored,
     * so the response does not reveal the account state).
     */
    public function sendPasswordResetNotification(#[\SensitiveParameter] $token): void
    {
        if ($this->isPendingActivation()) {
            return;
        }

        parent::sendPasswordResetNotification($token);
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

    /** @return HasOne<MenteeOnboarding, $this> */
    public function onboarding(): HasOne
    {
        return $this->hasOne(MenteeOnboarding::class, 'mentee_id');
    }

    /** @return HasMany<InitialAssessment, $this> */
    public function initialAssessments(): HasMany
    {
        return $this->hasMany(InitialAssessment::class, 'mentee_id');
    }

    /** @return HasMany<DevelopmentPlan, $this> */
    public function developmentPlans(): HasMany
    {
        return $this->hasMany(DevelopmentPlan::class, 'mentee_id');
    }

    /** Meetings the user is invited to (organized meetings: Meeting::involving()). @return BelongsToMany<Meeting, $this> */
    public function meetings(): BelongsToMany
    {
        return $this->belongsToMany(Meeting::class, 'meeting_participants')->withPivot('attendance')->withTimestamps();
    }

    /** Time zone used to display and enter times: the user's own, else the platform's. */
    public function timezoneName(): string
    {
        return $this->timezone ?: (string) config('app.timezone');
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

    /** @return HasMany<ConversationParticipant, $this> */
    public function conversationStates(): HasMany
    {
        return $this->hasMany(ConversationParticipant::class);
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

    /**
     * Emails and notifications are rendered in the user's language.
     */
    public function preferredLocale(): ?string
    {
        return $this->locale ?: null;
    }

    public function hasConfirmedTwoFactor(): bool
    {
        return $this->two_factor_secret !== null && $this->two_factor_confirmed_at !== null;
    }
}
