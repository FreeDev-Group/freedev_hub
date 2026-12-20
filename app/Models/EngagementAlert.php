<?php

namespace App\Models;

use App\Enums\AlertState;
use App\Enums\EngagementStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Follow-up record raised by the engagement monitor. `indicators` keeps the explanation
 * (the signals that were triggered) as it was when last evaluated.
 */
#[Fillable([
    'mentee_id', 'open_mentee_id', 'status', 'state', 'indicators', 'detected_at', 'evaluated_at',
    'acknowledged_at', 'acknowledged_by', 'resolved_at', 'resolved_by', 'resolution_note',
])]
class EngagementAlert extends Model
{
    protected function casts(): array
    {
        return [
            'status' => EngagementStatus::class,
            'state' => AlertState::class,
            'indicators' => 'array',
            'detected_at' => 'datetime',
            'evaluated_at' => 'datetime',
            'acknowledged_at' => 'datetime',
            'resolved_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function mentee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'mentee_id');
    }

    /** @return BelongsTo<User, $this> */
    public function acknowledger(): BelongsTo
    {
        return $this->belongsTo(User::class, 'acknowledged_by');
    }

    /** @return BelongsTo<User, $this> */
    public function resolver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'resolved_by');
    }

    public function isResolved(): bool
    {
        return $this->state === AlertState::Resolved;
    }

    /** @param Builder<EngagementAlert> $query */
    public function scopeUnresolved(Builder $query): void
    {
        $query->where('state', '!=', AlertState::Resolved);
    }
}
