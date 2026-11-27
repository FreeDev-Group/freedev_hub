<?php

namespace App\Enums;

use App\Enums\Contracts\HasBadge;

enum GoalStatus: string implements HasBadge
{
    case Open = 'open';
    case InProgress = 'in_progress';
    case Achieved = 'achieved';
    case Dropped = 'dropped';

    public function label(): string
    {
        return match ($this) {
            self::Open => __('Open'),
            self::InProgress => __('In progress'),
            self::Achieved => __('Achieved'),
            self::Dropped => __('Dropped'),
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::Open => 'zinc',
            self::InProgress => 'blue',
            self::Achieved => 'green',
            self::Dropped => 'red',
        };
    }

    public function isClosed(): bool
    {
        return in_array($this, [self::Achieved, self::Dropped], true);
    }
}
