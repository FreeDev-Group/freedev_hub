<?php

namespace App\Enums;

/**
 * Direct conversations have exactly two participants. Project, cohort and development plan
 * conversations derive their audience from the related record at read time.
 */
enum ConversationType: string
{
    case Direct = 'direct';
    case Project = 'project';
    case Cohort = 'cohort';
    case Plan = 'plan';

    public function label(): string
    {
        return match ($this) {
            self::Direct => __('Direct message'),
            self::Project => __('Project channel'),
            self::Cohort => __('Cohort channel'),
            self::Plan => __('Development plan discussion'),
        };
    }

    public function isChannel(): bool
    {
        return $this === self::Project || $this === self::Cohort;
    }
}
