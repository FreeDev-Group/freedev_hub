<?php

namespace App\Enums;

use App\Enums\Contracts\HasBadge;

enum SyncStatus: string implements HasBadge
{
    case Running = 'running';
    case Succeeded = 'succeeded';
    case Failed = 'failed';

    public function label(): string
    {
        return match ($this) {
            self::Running => __('Running'),
            self::Succeeded => __('Synchronized'),
            self::Failed => __('Failed'),
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::Running => 'blue',
            self::Succeeded => 'green',
            self::Failed => 'red',
        };
    }
}
