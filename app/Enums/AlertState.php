<?php

namespace App\Enums;

use App\Enums\Contracts\HasBadge;

enum AlertState: string implements HasBadge
{
    case Open = 'open';
    case Acknowledged = 'acknowledged';
    case Resolved = 'resolved';

    public function label(): string
    {
        return match ($this) {
            self::Open => __('Open'),
            self::Acknowledged => __('Acknowledged'),
            self::Resolved => __('Resolved'),
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::Open => 'red',
            self::Acknowledged => 'amber',
            self::Resolved => 'green',
        };
    }
}
