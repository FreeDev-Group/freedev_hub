<?php

namespace App\Enums;

use App\Enums\Contracts\HasBadge;

/**
 * Derived from users.is_active, activated_at and the invitation columns (never stored).
 */
enum AccountStatus: string implements HasBadge
{
    case Pending = 'pending';
    case Active = 'active';
    case InvitationExpired = 'expired';
    case DeliveryFailed = 'delivery_failed';
    case Deactivated = 'inactive';

    public function label(): string
    {
        return match ($this) {
            self::Pending => __('Pending activation'),
            self::Active => __('Active'),
            self::InvitationExpired => __('Invitation expired'),
            self::DeliveryFailed => __('Email delivery failed'),
            self::Deactivated => __('Deactivated'),
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::Pending => 'blue',
            self::Active => 'green',
            self::InvitationExpired => 'amber',
            self::DeliveryFailed => 'red',
            self::Deactivated => 'zinc',
        };
    }
}
