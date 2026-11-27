<?php

namespace App\Enums;

use App\Enums\Contracts\HasBadge;

/**
 * Monitored state. Unknown means the state could not be determined; it is never guessed.
 */
enum HealthStatus: string implements HasBadge
{
    case Ok = 'ok';
    case Warning = 'warning';
    case Failing = 'failing';
    case Unknown = 'unknown';

    public function label(): string
    {
        return match ($this) {
            self::Ok => __('Operational'),
            self::Warning => __('Warning'),
            self::Failing => __('Failing'),
            self::Unknown => __('Unknown'),
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::Ok => 'green',
            self::Warning => 'amber',
            self::Failing => 'red',
            self::Unknown => 'zinc',
        };
    }
}
