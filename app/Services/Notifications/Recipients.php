<?php

namespace App\Services\Notifications;

use App\Enums\Role;
use App\Models\Mentorship;
use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use Illuminate\Support\Collection;

/**
 * Resolves who is responsible for, or concerned by, a workflow record. Every
 * method returns active accounts only; the Notifier still excludes the actor,
 * deduplicates and checks each recipient's authorization to view the record.
 */
class Recipients
{
    /**
     * Organizational administrators (oversight). Super administrators handle technical
     * administration and receive no routine mentoring notifications.
     *
     * @return Collection<int, User>
     */
    public function administrators(): Collection
    {
        return User::active()->role(Role::Admin->value)->get();
    }

    /**
     * The current mentor of each given mentee (one active mentorship per mentee).
     *
     * @param  iterable<User>|User  $mentees
     * @return Collection<int, User>
     */
    public function activeMentorsOf(iterable|User $mentees): Collection
    {
        $ids = Collection::wrap($mentees instanceof User ? [$mentees] : $mentees)->pluck('id')->filter()->unique();

        if ($ids->isEmpty()) {
            return collect();
        }

        return User::active()
            ->whereIn('id', Mentorship::active()->whereIn('mentee_id', $ids)->select('mentor_id'))
            ->get();
    }

    /**
     * Lead mentors of a project (they manage it and review its tasks).
     *
     * @return Collection<int, User>
     */
    public function projectLeads(Project $project): Collection
    {
        return $project->leads()->where('users.is_active', true)->get();
    }

    /**
     * Every member of a project, leads and mentees.
     *
     * @return Collection<int, User>
     */
    public function projectMembers(Project $project): Collection
    {
        return $project->members()->where('users.is_active', true)->get();
    }

    /**
     * Everyone following a task: its assignees and the project's lead mentors.
     *
     * @return Collection<int, User>
     */
    public function taskFollowers(Task $task): Collection
    {
        $task->loadMissing(['assignees', 'project']);

        return $task->assignees->where('is_active', true)
            ->concat($this->projectLeads($task->project))
            ->unique('id')
            ->values();
    }
}
