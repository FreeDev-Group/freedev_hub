<?php

namespace App\Enums;

use App\Enums\Contracts\HasBadge;

enum AnnouncementPriority: string implements HasBadge
{
    case Low = 'low';
    case Normal = 'normal';
    case Important = 'important';
    case Critical = 'critical';

    public function label(): string
    {
        return match ($this) {
            self::Low => __('Low'),
            self::Normal => __('Normal'),
            self::Important => __('Important'),
            self::Critical => __('Critical'),
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::Low => 'zinc',
            self::Normal => 'blue',
            self::Important => 'amber',
            self::Critical => 'red',
        };
    }

    /** Important and critical announcements are pushed as notifications; others only appear in the list. */
    public function notifies(): bool
    {
        return $this === self::Important || $this === self::Critical;
    }

    public function rank(): int
    {
        return match ($this) {
            self::Critical => 3,
            self::Important => 2,
            self::Normal => 1,
            self::Low => 0,
        };
    }
}
