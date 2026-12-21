<?php

namespace App\Models;

use App\Enums\AnnouncementAudience;
use App\Enums\AnnouncementPriority;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Administrative announcement. Visible between publish_at and expires_at to its audience
 * (AnnouncementAudiences); withdrawn announcements are kept for history but hidden.
 */
#[Fillable(['author_id', 'title', 'body', 'html', 'audience', 'priority', 'is_pinned', 'requires_acknowledgement', 'publish_at', 'expires_at', 'notified_at', 'withdrawn_at'])]
class Announcement extends Model
{
    protected function casts(): array
    {
        return [
            'audience' => AnnouncementAudience::class,
            'priority' => AnnouncementPriority::class,
            'is_pinned' => 'boolean',
            'requires_acknowledgement' => 'boolean',
            'publish_at' => 'datetime',
            'expires_at' => 'datetime',
            'notified_at' => 'datetime',
            'withdrawn_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'author_id');
    }

    /** @return HasMany<AnnouncementTarget, $this> */
    public function targets(): HasMany
    {
        return $this->hasMany(AnnouncementTarget::class);
    }

    /** @return HasMany<AnnouncementRead, $this> */
    public function reads(): HasMany
    {
        return $this->hasMany(AnnouncementRead::class);
    }

    public function isLive(): bool
    {
        return $this->withdrawn_at === null && $this->publish_at->isPast() && ($this->expires_at === null || $this->expires_at->isFuture());
    }

    public function isScheduled(): bool
    {
        return $this->withdrawn_at === null && $this->publish_at->isFuture();
    }

    public function isExpired(): bool
    {
        return $this->expires_at !== null && ! $this->expires_at->isFuture();
    }

    /** @param  Builder<Announcement>  $query */
    public function scopeLive(Builder $query): void
    {
        $query->whereNull('withdrawn_at')->where('publish_at', '<=', now())
            ->where(fn ($q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', now()));
    }
}
