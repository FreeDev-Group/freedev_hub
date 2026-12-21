<?php

namespace App\Enums;

use App\Enums\Contracts\HasBadge;

enum ReportStatus: string implements HasBadge
{
    case Open = 'open';
    case Dismissed = 'dismissed';
    case Actioned = 'actioned';

    public function label(): string
    {
        return match ($this) {
            self::Open => __('Open'),
            self::Dismissed => __('Dismissed'),
            self::Actioned => __('Message removed'),
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::Open => 'amber',
            self::Dismissed => 'zinc',
            self::Actioned => 'red',
        };
    }
}
