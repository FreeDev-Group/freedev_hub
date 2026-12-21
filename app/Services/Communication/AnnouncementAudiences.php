<?php

namespace App\Services\Communication;

use App\Enums\AnnouncementAudience;
use App\Enums\Role;
use App\Models\Announcement;
use App\Models\Mentorship;
use App\Models\ProjectMember;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Who an announcement is for. Organizational users only (administrators, mentors, mentees):
 * super administrators are not part of any audience. A cohort audience includes the cohort's
 * members and the mentors of its mentees.
 */
class AnnouncementAudiences
{
    public function __construct(protected CommunicationAccess $access) {}

    /**
     * Live announcements addressed to the user.
     *
     * @return Builder<Announcement>
     */
    public function visibleTo(User $user): Builder
    {
        $roles = $user->getRoleNames();
        $organizational = $roles->intersect([Role::Admin->value, Role::Mentor->value, Role::Mentee->value])->isNotEmpty();

        if (! $organizational || ! $user->is_active) {
            return Announcement::query()->whereRaw('1 = 0');
        }

        $cohortIds = $this->access->cohortIds($user);
        $target = fn (string $type, $ids) => fn ($q) => $q->select('announcement_id')->from('announcement_targets')
            ->where('target_type', $type)->whereIn('target_id', $ids);

        return Announcement::query()->live()->where(function (Builder $q) use ($user, $roles, $cohortIds, $target) {
            $q->where('audience', AnnouncementAudience::Everyone->value)
                ->orWhere('author_id', $user->id)
                ->when($roles->contains(Role::Mentor->value), fn ($q) => $q->orWhere('audience', AnnouncementAudience::Mentors->value))
                ->when($roles->contains(Role::Mentee->value), fn ($q) => $q->orWhere('audience', AnnouncementAudience::Mentees->value))
                ->orWhere(fn ($q) => $q->where('audience', AnnouncementAudience::Cohorts->value)->whereIn('id', $target('cohort', $cohortIds ?: [0])))
                ->orWhere(fn ($q) => $q->where('audience', AnnouncementAudience::Projects->value)
                    ->whereIn('id', $target('project', ProjectMember::where('user_id', $user->id)->select('project_id'))))
                ->orWhere(fn ($q) => $q->where('audience', AnnouncementAudience::Users->value)->whereIn('id', $target('user', [$user->id])));
        });
    }

    public function isFor(User $user, Announcement $announcement): bool
    {
        return $this->visibleTo($user)->whereKey($announcement->id)->exists();
    }

    /**
     * Active organizational users the announcement is addressed to.
     *
     * @return Collection<int, User>
     */
    public function recipients(Announcement $announcement): Collection
    {
        $ids = $announcement->targets()->pluck('target_id');
        $organizational = fn (Builder $q) => $q->whereHas('roles', fn ($r) => $r->whereIn('name', [Role::Admin->value, Role::Mentor->value, Role::Mentee->value]));
        $query = User::query()->active()->tap($organizational);

        return match ($announcement->audience) {
            AnnouncementAudience::Everyone => $query->get(),
            AnnouncementAudience::Mentors => $query->role(Role::Mentor->value)->get(),
            AnnouncementAudience::Mentees => $query->role(Role::Mentee->value)->get(),
            AnnouncementAudience::Cohorts => $query->where(fn ($q) => $q->whereIn('cohort_id', $ids)
                ->orWhere(fn ($q) => $q->whereHas('roles', fn ($r) => $r->where('name', Role::Mentor->value))
                    ->whereIn('id', Mentorship::active()->whereIn('mentee_id', User::whereIn('cohort_id', $ids)->select('id'))->select('mentor_id'))))->get(),
            AnnouncementAudience::Projects => $query->whereIn('id', ProjectMember::whereIn('project_id', $ids)->select('user_id'))->get(),
            AnnouncementAudience::Users => $query->whereIn('id', $ids)->get(),
        };
    }
}
