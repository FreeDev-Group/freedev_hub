<?php

namespace App\Policies;

use App\Enums\Permission;
use App\Models\MenteeOnboarding;
use App\Models\User;

class MenteeOnboardingPolicy
{
    /** The mentee, their active mentor, or monitoring administrators. */
    public function view(User $actor, MenteeOnboarding $onboarding): bool
    {
        return $actor->id === $onboarding->mentee_id
            || $actor->can(Permission::MonitorMentorship->value)
            || $this->manage($actor, $onboarding);
    }

    /** Mentor steps, GitHub requirement and approval: the active mentor only. */
    public function manage(User $actor, MenteeOnboarding $onboarding): bool
    {
        $onboarding->loadMissing('mentee');

        return $actor->id !== $onboarding->mentee_id
            && $actor->can(Permission::ManageMentees->value)
            && $actor->isMentorOf($onboarding->mentee);
    }
}
