<?php

namespace App\Models;

use App\Enums\MeetingStatus;
use App\Enums\MeetingType;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * Times are stored in the application time zone; `timezone` records the organizer's zone used
 * when scheduling. Every viewer sees times in their own zone (App\Support\UserTime).
 */
#[Fillable([
    'organizer_id', 'type', 'title', 'description', 'agenda', 'starts_at', 'ends_at', 'timezone', 'location',
    'meeting_url', 'provider', 'provider_reference', 'status', 'reschedule_count', 'completed_at', 'cancelled_at',
    'cancelled_by', 'cancel_reason',
])]
class Meeting extends Model
{
    protected function casts(): array
    {
        return [
            'type' => MeetingType::class,
            'status' => MeetingStatus::class,
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
            'completed_at' => 'datetime',
            'cancelled_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function organizer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'organizer_id');
    }

    /** Invited people (the organizer is not a participant row). @return BelongsToMany<User, $this> */
    public function participants(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'meeting_participants')->withPivot('attendance')->withTimestamps();
    }

    /** @return HasMany<MeetingChange, $this> */
    public function changes(): HasMany
    {
        return $this->hasMany(MeetingChange::class)->latest('created_at')->latest('id');
    }

    /** @return HasOne<MeetingReport, $this> */
    public function report(): HasOne
    {
        return $this->hasOne(MeetingReport::class);
    }

    /** @return HasMany<MeetingActionItem, $this> */
    public function actionItems(): HasMany
    {
        return $this->hasMany(MeetingActionItem::class);
    }

    /** @return HasMany<MeetingPrivateNote, $this> */
    public function privateNotes(): HasMany
    {
        return $this->hasMany(MeetingPrivateNote::class);
    }

    public function involves(User $user): bool
    {
        return $this->organizer_id === $user->id
            || ($this->relationLoaded('participants')
                ? $this->participants->contains('id', $user->id)
                : $this->participants()->whereKey($user->id)->exists());
    }

    /** Organizer and participants. @return list<int> */
    public function attendeeIds(): array
    {
        return collect([$this->organizer_id])->concat($this->participants()->pluck('users.id'))->unique()->values()->all();
    }

    /** Meetings the user organizes or attends. @param Builder<Meeting> $query */
    public function scopeInvolving(Builder $query, User $user): void
    {
        $query->where(fn ($q) => $q->where('organizer_id', $user->id)
            ->orWhereHas('participants', fn ($p) => $p->whereKey($user->id)));
    }

    /** @param Builder<Meeting> $query */
    public function scopeUpcoming(Builder $query): void
    {
        $query->whereIn('status', MeetingStatus::upcoming())->where('ends_at', '>=', now());
    }
}
