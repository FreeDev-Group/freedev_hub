<?php

namespace App\Enums;

use App\Enums\Contracts\HasBadge;

enum EvaluationStatus: string implements HasBadge
{
    case Draft = 'draft';
    case Published = 'published';

    public function label(): string
    {
        return match ($this) {
            self::Draft => __('Draft'),
            self::Published => __('Published'),
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::Draft => 'amber',
            self::Published => 'green',
        };
    }
}
