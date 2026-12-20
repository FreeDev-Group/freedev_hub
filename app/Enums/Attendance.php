<?php

namespace App\Enums;

use App\Enums\Contracts\HasBadge;

enum Attendance: string implements HasBadge
{
    case Attended = 'attended';
    case Missed = 'missed';
    case Excused = 'excused';

    public function label(): string
    {
        return match ($this) {
            self::Attended => __('Attended'),
            self::Missed => __('Missed'),
            self::Excused => __('Excused'),
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::Attended => 'green',
            self::Missed => 'red',
            self::Excused => 'zinc',
        };
    }
}
