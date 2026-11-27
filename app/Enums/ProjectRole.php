<?php

namespace App\Enums;

use App\Enums\Contracts\HasBadge;

enum ProjectRole: string implements HasBadge
{
    /** Mentor leading the project: manages it and reviews work. */
    case Lead = 'lead';

    /** Participating mentee. */
    case Member = 'member';

    public function label(): string
    {
        return match ($this) {
            self::Lead => __('Lead mentor'),
            self::Member => __('Member'),
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::Lead => 'blue',
            self::Member => 'zinc',
        };
    }
}
