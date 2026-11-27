<?php

namespace App\Enums;

use App\Enums\Contracts\HasBadge;

/**
 * Synchronized GitHub activity. Indicators only: never a measure of competency.
 */
enum GitHubActivityType: string implements HasBadge
{
    case Commit = 'commit';
    case Issue = 'issue';
    case PullRequest = 'pull_request';
    case Review = 'review';

    public function label(): string
    {
        return match ($this) {
            self::Commit => __('Commits'),
            self::Issue => __('Issues'),
            self::PullRequest => __('Pull requests'),
            self::Review => __('Code reviews'),
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::Commit => 'zinc',
            self::Issue => 'amber',
            self::PullRequest => 'blue',
            self::Review => 'violet',
        };
    }
}
