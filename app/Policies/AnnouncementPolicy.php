<?php

namespace App\Policies;

use App\Enums\Permission;
use App\Models\Announcement;
use App\Models\User;
use App\Services\Communication\AnnouncementAudiences;
use App\Services\Communication\CommunicationAccess;

class AnnouncementPolicy
{
    public function __construct(protected AnnouncementAudiences $audiences, protected CommunicationAccess $access) {}

    public function viewAny(User $actor): bool
    {
        return $this->access->enabled() && ($this->access->canMessage($actor) || $this->manage($actor));
    }

    /** Publishers see every announcement (scheduled, expired, withdrawn); others only live ones for them. */
    public function view(User $actor, Announcement $announcement): bool
    {
        return $this->manage($actor) || $this->audiences->isFor($actor, $announcement);
    }

    public function create(User $actor): bool
    {
        return $this->manage($actor);
    }

    public function update(User $actor, Announcement $announcement): bool
    {
        return $this->manage($actor) && $announcement->withdrawn_at === null;
    }

    public function acknowledge(User $actor, Announcement $announcement): bool
    {
        return $announcement->requires_acknowledgement && $this->audiences->isFor($actor, $announcement);
    }

    protected function manage(User $actor): bool
    {
        return $this->access->enabled() && $actor->is_active && $actor->can(Permission::PublishAnnouncements->value);
    }
}
