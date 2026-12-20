<?php

namespace App\Enums;

use App\Enums\Contracts\HasBadge;

/**
 * Meetings are never deleted: cancelled and completed meetings stay in the history.
 */
enum MeetingStatus: string implements HasBadge
{
    case Scheduled = 'scheduled';
    case Rescheduled = 'rescheduled';
    case Completed = 'completed';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::Scheduled => __('Scheduled'),
            self::Rescheduled => __('Rescheduled'),
            self::Completed => __('Completed'),
            self::Cancelled => __('Cancelled'),
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::Scheduled => 'blue',
            self::Rescheduled => 'amber',
            self::Completed => 'green',
            self::Cancelled => 'red',
        };
    }

    /** Still to take place (scheduled or moved to a new time). */
    public function isUpcoming(): bool
    {
        return in_array($this, [self::Scheduled, self::Rescheduled], true);
    }

    /** @return list<self> */
    public static function upcoming(): array
    {
        return [self::Scheduled, self::Rescheduled];
    }
}
