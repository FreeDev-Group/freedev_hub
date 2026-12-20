<?php

namespace App\Enums;

use App\Enums\Contracts\HasBadge;

/**
 * Follow-up signal computed from platform activity; never a competency or performance score.
 */
enum EngagementStatus: string implements HasBadge
{
    case Active = 'active';
    case NeedsAttention = 'needs_attention';
    case FollowUpRequired = 'follow_up_required';
    case Inactive = 'inactive';

    public function label(): string
    {
        return match ($this) {
            self::Active => __('Active'),
            self::NeedsAttention => __('Needs attention'),
            self::FollowUpRequired => __('Follow-up required'),
            self::Inactive => __('Inactive'),
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::Active => 'green',
            self::NeedsAttention => 'amber',
            self::FollowUpRequired => 'orange',
            self::Inactive => 'red',
        };
    }

    /** Higher is more urgent; used to detect escalations. */
    public function severity(): int
    {
        return match ($this) {
            self::Active => 0,
            self::NeedsAttention => 1,
            self::FollowUpRequired => 2,
            self::Inactive => 3,
        };
    }
}
