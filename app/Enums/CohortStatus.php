<?php

namespace App\Enums;

use App\Enums\Contracts\HasBadge;

enum CohortStatus: string implements HasBadge
{
    case Planned = 'planned';
    case Active = 'active';
    case Completed = 'completed';
    case Archived = 'archived';

    public function label(): string
    {
        return match ($this) {
            self::Planned => __('Planned'),
            self::Active => __('Active'),
            self::Completed => __('Completed'),
            self::Archived => __('Archived'),
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::Planned => 'amber',
            self::Active => 'green',
            self::Completed => 'blue',
            self::Archived => 'zinc',
        };
    }
}
