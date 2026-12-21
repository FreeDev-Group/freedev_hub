<?php

namespace App\Models;

use App\Enums\ChannelKind;
use App\Enums\ConversationType;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A direct conversation (two participants), a project or cohort channel, or the discussion of a
 * development plan. Who may read or post is decided by CommunicationAccess, never by this row alone.
 */
#[Fillable(['type', 'kind', 'slug', 'name', 'topic', 'direct_key', 'project_id', 'cohort_id', 'development_plan_id', 'is_default', 'created_by', 'last_message_at', 'archived_at', 'archived_by'])]
class Conversation extends Model
{
    protected function casts(): array
    {
        return [
            'type' => ConversationType::class,
            'kind' => ChannelKind::class,
            'is_default' => 'boolean',
            'last_message_at' => 'datetime',
            'archived_at' => 'datetime',
        ];
    }

    /** @return HasMany<ConversationParticipant, $this> */
    public function participants(): HasMany
    {
        return $this->hasMany(ConversationParticipant::class);
    }

    /** @return BelongsToMany<User, $this> */
    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'conversation_participants');
    }

    /** @return HasMany<Message, $this> */
    public function messages(): HasMany
    {
        return $this->hasMany(Message::class);
    }

    /** @return BelongsTo<Project, $this> */
    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    /** @return BelongsTo<Cohort, $this> */
    public function cohort(): BelongsTo
    {
        return $this->belongsTo(Cohort::class);
    }

    /** @return BelongsTo<DevelopmentPlan, $this> */
    public function plan(): BelongsTo
    {
        return $this->belongsTo(DevelopmentPlan::class, 'development_plan_id');
    }

    public function isDirect(): bool
    {
        return $this->type === ConversationType::Direct;
    }

    public function isArchived(): bool
    {
        return $this->archived_at !== null;
    }

    public static function directKey(int $a, int $b): string
    {
        return min($a, $b).':'.max($a, $b);
    }

    /** The other member of a direct conversation. */
    public function counterpart(User $viewer): ?User
    {
        if (! $this->isDirect()) {
            return null;
        }

        $this->loadMissing('users:id,name,username,is_active');

        return $this->users->firstWhere('id', '!=', $viewer->id);
    }

    /** Display name for the viewer: the other person, or the channel and its scope. */
    public function title(User $viewer): string
    {
        return match ($this->type) {
            ConversationType::Direct => $this->counterpart($viewer)?->name ?? __('Former participant'),
            ConversationType::Plan => __('Plan: :title', ['title' => $this->plan?->title ?? '—']),
            default => $this->name ?? $this->kind?->label() ?? __('Channel'),
        };
    }

    /** Project or cohort name for channels. */
    public function scopeLabel(): ?string
    {
        return match ($this->type) {
            ConversationType::Project => $this->project?->name,
            ConversationType::Cohort => $this->cohort?->name,
            ConversationType::Plan => $this->plan?->mentee?->name,
            default => null,
        };
    }

    public function icon(): string
    {
        return match ($this->type) {
            ConversationType::Direct => 'user',
            ConversationType::Plan => 'map',
            default => $this->kind?->icon() ?? 'hashtag',
        };
    }
}
