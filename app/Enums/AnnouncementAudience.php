<?php

namespace App\Enums;

enum AnnouncementAudience: string
{
    case Everyone = 'everyone';
    case Mentors = 'mentors';
    case Mentees = 'mentees';
    case Cohorts = 'cohorts';
    case Projects = 'projects';
    case Users = 'users';

    public function label(): string
    {
        return match ($this) {
            self::Everyone => __('All organizational users'),
            self::Mentors => __('All mentors'),
            self::Mentees => __('All mentees'),
            self::Cohorts => __('Selected cohorts'),
            self::Projects => __('Selected projects'),
            self::Users => __('Specific users'),
        };
    }

    /** Target type stored in announcement_targets for selective audiences. */
    public function targetType(): ?string
    {
        return match ($this) {
            self::Cohorts => 'cohort',
            self::Projects => 'project',
            self::Users => 'user',
            default => null,
        };
    }
}
