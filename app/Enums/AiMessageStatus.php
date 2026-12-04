<?php

namespace App\Enums;

use App\Enums\Contracts\HasBadge;

/**
 * Lifecycle of an assistant answer: Queued → Generating → Completed | Failed | Cancelled.
 * User messages are stored as Completed.
 */
enum AiMessageStatus: string implements HasBadge
{
    case Queued = 'queued';
    case Generating = 'generating';
    case Completed = 'completed';
    case Failed = 'failed';
    case Cancelled = 'cancelled';

    /**
     * @return list<self>
     */
    public static function pending(): array
    {
        return [self::Queued, self::Generating];
    }

    public function isPending(): bool
    {
        return in_array($this, self::pending(), true);
    }

    public function canRetry(): bool
    {
        return $this === self::Failed || $this === self::Cancelled;
    }

    public function label(): string
    {
        return match ($this) {
            self::Queued => __('Queued'),
            self::Generating => __('Generating'),
            self::Completed => __('Completed'),
            self::Failed => __('Failed'),
            self::Cancelled => __('Stopped'),
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::Queued => 'zinc',
            self::Generating => 'blue',
            self::Completed => 'green',
            self::Failed => 'red',
            self::Cancelled => 'amber',
        };
    }
}
