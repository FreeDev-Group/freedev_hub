<?php

namespace App\Services\Mentorship;

use App\Enums\Permission;
use App\Enums\Role;
use App\Models\CohortObjective;
use App\Models\Mentorship;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Who may follow which mentees and cohorts. Always derived from active mentorships, so a former
 * mentor loses access as soon as the mentee is reassigned.
 */
class MentorshipScope
{
    public function monitors(User $user): bool
    {
        return $user->can(Permission::MonitorMentorship->value);
    }

    public function mentors(User $user): bool
    {
        return $user->can(Permission::ManageMentees->value);
    }

    /**
     * Restricts a query on a `mentee_id` column: everything (monitoring administrators), active
     * mentees (mentors), own records (mentees), nothing otherwise.
     *
     * @template TModel of \Illuminate\Database\Eloquent\Model
     *
     * @param  Builder<TModel>  $query
     * @return Builder<TModel>
     */
    public function restrict(Builder $query, User $user, string $column = 'mentee_id'): Builder
    {
        return match (true) {
            $this->monitors($user) => $query,
            $this->mentors($user) => $query->whereIn($column, $this->activeMenteeIdsQuery($user)),
            $user->hasRoleEnum(Role::Mentee) => $query->where($column, $user->id),
            default => $query->whereRaw('1 = 0'),
        };
    }

    /** @return Builder<Mentorship> */
    public function activeMenteeIdsQuery(User $mentor): Builder
    {
        return Mentorship::active()->where('mentor_id', $mentor->id)->select('mentee_id');
    }

    /**
     * Mentees the user follows (active mentorships), or every active mentee for monitoring administrators.
     *
     * @return Builder<User>
     */
    public function mentees(User $user): Builder
    {
        $query = User::query()->role(Role::Mentee->value)->where('is_active', true);

        return match (true) {
            $this->monitors($user) => $query,
            $this->mentors($user) => $query->whereIn('id', $this->activeMenteeIdsQuery($user)),
            default => $query->whereRaw('1 = 0'),
        };
    }

    /**
     * Cohorts a mentor may follow: their own, those of their active mentees and those where they
     * are responsible for an objective.
     *
     * @return Collection<int, int>
     */
    public function cohortIds(User $user): Collection
    {
        if ($this->monitors($user)) {
            return collect();
        }

        return collect([$user->cohort_id])
            ->concat(User::whereIn('id', $this->activeMenteeIdsQuery($user))->whereNotNull('cohort_id')->pluck('cohort_id'))
            ->concat(CohortObjective::whereHas('mentors', fn ($q) => $q->whereKey($user->id))->pluck('cohort_id'))
            ->filter()
            ->unique()
            ->values();
    }
}
