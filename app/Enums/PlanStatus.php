<?php

namespace App\Enums;

use App\Enums\Contracts\HasBadge;

/**
 * Individual development plan lifecycle.
 */
enum PlanStatus: string implements HasBadge
{
    case Draft = 'draft';
    case Active = 'active';
    case OnHold = 'on_hold';
    case Completed = 'completed';
    case Archived = 'archived';

    public function label(): string
    {
        return match ($this) {
            self::Draft => __('Draft'),
            self::Active => __('Active'),
            self::OnHold => __('On hold'),
            self::Completed => __('Completed'),
            self::Archived => __('Archived'),
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::Draft => 'zinc',
            self::Active => 'blue',
            self::OnHold => 'amber',
            self::Completed => 'green',
            self::Archived => 'zinc',
        };
    }

    /**
     * Allowed transitions. Archived is final; completed plans can only be archived.
     *
     * @return list<self>
     */
    public function transitions(): array
    {
        return match ($this) {
            self::Draft => [self::Active, self::Archived],
            self::Active => [self::OnHold, self::Completed, self::Archived],
            self::OnHold => [self::Active, self::Completed, self::Archived],
            self::Completed => [self::Archived],
            self::Archived => [],
        };
    }

    public function canTransitionTo(self $status): bool
    {
        return in_array($status, $this->transitions(), true);
    }

    /** Plans the mentor still works on (content can be edited). */
    public function isEditable(): bool
    {
        return in_array($this, [self::Draft, self::Active, self::OnHold], true);
    }
}
