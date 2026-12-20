<?php

namespace App\Policies;

use App\Enums\MeetingStatus;
use App\Enums\Permission;
use App\Enums\Role;
use App\Models\Meeting;
use App\Models\User;

class MeetingPolicy
{
    public function viewAny(User $actor): bool
    {
        return $actor->can(Permission::ManageMeetings->value) || $actor->can(Permission::MonitorMentorship->value) || $actor->hasRoleEnum(Role::Mentee);
    }

    public function create(User $actor): bool
    {
        return $actor->can(Permission::ManageMeetings->value);
    }

    /** Organizer, participants, and monitoring administrators. */
    public function view(User $actor, Meeting $meeting): bool
    {
        return $meeting->involves($actor) || $actor->can(Permission::MonitorMentorship->value);
    }

    public function update(User $actor, Meeting $meeting): bool
    {
        return $actor->id === $meeting->organizer_id && $meeting->status->isUpcoming() && $actor->can(Permission::ManageMeetings->value);
    }

    public function cancel(User $actor, Meeting $meeting): bool
    {
        return $this->update($actor, $meeting);
    }

    public function complete(User $actor, Meeting $meeting): bool
    {
        return $this->update($actor, $meeting) && ! $meeting->starts_at->isFuture();
    }

    /** Reports and follow-up actions are written by the organizer of a held meeting. */
    public function writeReport(User $actor, Meeting $meeting): bool
    {
        return $actor->id === $meeting->organizer_id && $meeting->status === MeetingStatus::Completed && $actor->can(Permission::ManageMeetings->value);
    }

    /** Drafts: the organizer only. Published reports: whoever may view the meeting. */
    public function viewReport(User $actor, Meeting $meeting): bool
    {
        if ($actor->id === $meeting->organizer_id) {
            return true;
        }

        $report = $meeting->relationLoaded('report') ? $meeting->report : $meeting->report()->first();

        return $report?->isPublished() === true && $this->view($actor, $meeting);
    }

    /**
     * Private notes are personal to mentors and administrators taking part in the meeting;
     * each author reads only their own (enforced by querying on author_id).
     */
    public function writePrivateNote(User $actor, Meeting $meeting): bool
    {
        return ! $actor->hasRoleEnum(Role::Mentee) && $meeting->involves($actor);
    }
}
