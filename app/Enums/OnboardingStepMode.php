<?php

namespace App\Enums;

use App\Enums\Contracts\HasBadge;

/**
 * Who completes an onboarding step: the platform (automatic check), the mentee or the mentor.
 */
enum OnboardingStepMode: string implements HasBadge
{
    case Automatic = 'automatic';
    case Mentee = 'mentee';
    case Mentor = 'mentor';

    public function label(): string
    {
        return match ($this) {
            self::Automatic => __('Automatic'),
            self::Mentee => __('Completed by the mentee'),
            self::Mentor => __('Completed by the mentor'),
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::Automatic => 'zinc',
            self::Mentee => 'blue',
            self::Mentor => 'violet',
        };
    }
}
