<?php

namespace App\Enums;

use App\Enums\Contracts\HasBadge;

/**
 * Review workflow shared by training and tasks:
 * Assigned -> In progress -> Pending review -> Validated
 * Pending review -> Changes requested -> In progress
 *
 * Submission and validation transitions are delivered with the Review Center (Phase 05).
 */
enum WorkStatus: string implements HasBadge
{
    case Assigned = 'assigned';
    case InProgress = 'in_progress';
    case PendingReview = 'pending_review';
    case ChangesRequested = 'changes_requested';
    case Validated = 'validated';

    public function label(): string
    {
        return match ($this) {
            self::Assigned => __('Assigned'),
            self::InProgress => __('In progress'),
            self::PendingReview => __('Pending review'),
            self::ChangesRequested => __('Changes requested'),
            self::Validated => __('Validated'),
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::Assigned => 'zinc',
            self::InProgress => 'blue',
            self::PendingReview => 'amber',
            self::ChangesRequested => 'red',
            self::Validated => 'green',
        };
    }

    /**
     * @return list<self>
     */
    public static function open(): array
    {
        return [self::Assigned, self::InProgress, self::PendingReview, self::ChangesRequested];
    }
}
