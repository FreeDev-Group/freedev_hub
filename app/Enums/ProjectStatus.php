<?php

namespace App\Enums;

use App\Enums\Contracts\HasBadge;

enum ProjectStatus: string implements HasBadge
{
    case Planning = 'planning';
    case Active = 'active';
    case OnHold = 'on_hold';
    case Completed = 'completed';

    public function label(): string
    {
        return match ($this) {
            self::Planning => __('Planning'),
            self::Active => __('Active'),
            self::OnHold => __('On hold'),
            self::Completed => __('Completed'),
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::Planning => 'amber',
            self::Active => 'blue',
            self::OnHold => 'zinc',
            self::Completed => 'green',
        };
    }
}
