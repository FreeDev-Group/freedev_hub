<?php

namespace App\Enums;

use App\Enums\Contracts\HasBadge;

enum ReviewDecision: string implements HasBadge
{
    case Approved = 'approved';
    case ChangesRequested = 'changes_requested';

    public function label(): string
    {
        return match ($this) {
            self::Approved => __('Approved'),
            self::ChangesRequested => __('Changes requested'),
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::Approved => 'green',
            self::ChangesRequested => 'red',
        };
    }

    public function resultingStatus(): WorkStatus
    {
        return match ($this) {
            self::Approved => WorkStatus::Validated,
            self::ChangesRequested => WorkStatus::ChangesRequested,
        };
    }
}
