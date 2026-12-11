<?php

namespace App\Actions\Mentorship;

use App\Actions\Users\CreateUser;
use App\Enums\CohortStatus;
use App\Enums\Locale;
use App\Enums\Role;
use App\Models\Cohort;
use App\Models\User;
use App\Services\Notifier;
use App\Services\System\AuditLogger;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * A mentor creates and invites a mentee who is assigned to them. The role (mentee) and the
 * mentor (the acting user) are fixed server-side; nothing submitted can change them.
 * Account, mentorship and audit records are written in one transaction; the invitation
 * (CreateUser → SendUserInvitation) and notifications go out only after it commits.
 * Existing accounts are never modified: the mentor is referred to an administrator.
 */
class CreateMentee
{
    public const MAX_PER_HOUR = 10;

    public function __construct(
        protected CreateUser $createUser,
        protected AssignMentor $assignMentor,
        protected AuditLogger $audit,
        protected Notifier $notifier,
    ) {}

    /**
     * @param  array<string, mixed>  $input  name, email, locale, cohort_id (any other key is ignored)
     */
    public function handle(User $mentor, array $input): User
    {
        Gate::forUser($mentor)->authorize('createMentee');

        $input['email'] = Str::lower(trim((string) ($input['email'] ?? '')));

        $data = Validator::make($input, [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255'],
            'locale' => ['required', Rule::enum(Locale::class)],
            'cohort_id' => ['nullable', 'integer', Rule::in(self::cohortsFor($mentor)->pluck('id')->all())],
        ], [
            'cohort_id.in' => __('Select one of your cohorts.'),
        ])->validate();

        if (User::where('email', $data['email'])->exists()) {
            throw self::existingAccount();
        }

        $key = 'mentee-create:'.$mentor->id;

        if (RateLimiter::tooManyAttempts($key, self::MAX_PER_HOUR)) {
            throw ValidationException::withMessages(['email' => __('Too many new mentees. Try again in :minutes min.', [
                'minutes' => (int) ceil(RateLimiter::availableIn($key) / 60),
            ])]);
        }

        RateLimiter::hit($key, 3600);

        try {
            return DB::transaction(function () use ($mentor, $data) {
                $mentee = $this->createUser->handle([
                    'name' => $data['name'],
                    'email' => $data['email'],
                    'locale' => $data['locale'],
                    'cohort_id' => $data['cohort_id'] ?? null,
                    'role' => Role::Mentee->value,
                ], $mentor);

                $this->assignMentor->handle($mentor, $mentee, $mentor);

                $this->audit->record('mentees.created_by_mentor', $mentee, [
                    'email' => $mentee->email,
                    'mentor_id' => $mentor->id,
                    'cohort_id' => $mentee->cohort_id,
                ], $mentor);

                $this->notifier->menteeCreated($mentee, $mentor);

                return $mentee;
            });
        } catch (UniqueConstraintViolationException) {
            // Concurrent request created the same address first.
            throw self::existingAccount();
        }
    }

    /**
     * Cohorts a mentor may place a new mentee in: planned or active cohorts the mentor
     * belongs to or already mentors someone in.
     *
     * @return Collection<int, Cohort>
     */
    public static function cohortsFor(User $mentor): Collection
    {
        return Cohort::query()
            ->whereIn('status', [CohortStatus::Planned, CohortStatus::Active])
            ->where(fn ($q) => $q
                ->whereKey($mentor->cohort_id ?? 0)
                ->orWhereHas('members.activeMentorship', fn ($q) => $q->where('mentor_id', $mentor->id)))
            ->orderBy('name')
            ->get(['id', 'name']);
    }

    private static function existingAccount(): ValidationException
    {
        return ValidationException::withMessages([
            'email' => __('An account already uses this email address. Ask an administrator to assign this person to you.'),
        ]);
    }
}
