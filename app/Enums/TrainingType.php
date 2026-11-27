<?php

namespace App\Enums;

use App\Enums\Contracts\HasBadge;

enum TrainingType: string implements HasBadge
{
    case Internal = 'internal';
    case External = 'external';

    public function label(): string
    {
        return match ($this) {
            self::Internal => __('Internal'),
            self::External => __('External'),
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::Internal => 'violet',
            self::External => 'zinc',
        };
    }
}
