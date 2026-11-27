<?php

namespace App\Policies;

use App\Enums\Feature;
use App\Enums\Permission;
use App\Models\Resource;
use App\Models\User;
use App\Services\System\Features;

class ResourcePolicy
{
    public function viewAny(User $actor): bool
    {
        return $actor->can(Permission::ViewResources->value) && app(Features::class)->enabled(Feature::ResourceCenter);
    }

    /**
     * Published, matching the role/cohort rules. Managers can open any resource.
     */
    public function view(User $actor, Resource $resource): bool
    {
        return $this->manage($actor) || ($this->viewAny($actor) && $resource->isVisibleTo($actor));
    }

    public function manage(User $actor): bool
    {
        return $actor->can(Permission::ManageResources->value);
    }
}
