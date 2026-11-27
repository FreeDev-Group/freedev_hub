<?php

namespace App\Enums;

use App\Enums\Contracts\HasBadge;

enum SubmissionStatus: string implements HasBadge
{
    case Pending = 'pending';
    case Approved = 'approved';
    case ChangesRequested = 'changes_requested';

    public function label(): string
    {
        return match ($this) {
            self::Pending => __('Pending review'),
            self::Approved => __('Approved'),
            self::ChangesRequested => __('Changes requested'),
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::Pending => 'amber',
            self::Approved => 'green',
            self::ChangesRequested => 'red',
        };
    }
}
