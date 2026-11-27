<?php

namespace App\Enums;

use App\Enums\Contracts\HasBadge;

enum CompetencyLevel: int implements HasBadge
{
    case NotAcquired = 0;
    case Beginner = 1;
    case Assisted = 2;
    case Autonomous = 3;
    case Advanced = 4;

    public function label(): string
    {
        return match ($this) {
            self::NotAcquired => __('Not acquired'),
            self::Beginner => __('Beginner'),
            self::Assisted => __('Assisted practitioner'),
            self::Autonomous => __('Autonomous'),
            self::Advanced => __('Advanced'),
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::NotAcquired => 'zinc',
            self::Beginner => 'amber',
            self::Assisted => 'sky',
            self::Autonomous => 'blue',
            self::Advanced => 'emerald',
        };
    }

    public static function max(): self
    {
        return self::Advanced;
    }
}
