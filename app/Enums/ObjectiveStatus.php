<?php

namespace App\Enums;

use App\Enums\Contracts\HasBadge;

enum ObjectiveStatus: string implements HasBadge
{
    case Active = 'active';
    case Achieved = 'achieved';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::Active => __('Active'),
            self::Achieved => __('Achieved'),
            self::Cancelled => __('Cancelled'),
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::Active => 'blue',
            self::Achieved => 'green',
            self::Cancelled => 'zinc',
        };
    }
}
