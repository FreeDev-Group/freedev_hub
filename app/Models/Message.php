<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/**
 * `html` is rendered from `body` by MessageRenderer (raw HTML escaped, unsafe links removed).
 * Deleted messages keep their row (thread structure, reports) with the content cleared.
 * A message never validates work, training or competencies: the optional `subject` is only a reference.
 */
#[Fillable(['conversation_id', 'user_id', 'parent_id', 'body', 'html', 'subject_type', 'subject_id', 'references', 'pinned_at', 'pinned_by', 'edited_at', 'deleted_at', 'deleted_by'])]
class Message extends Model
{
    protected function casts(): array
    {
        return [
            'references' => 'array',
            'pinned_at' => 'datetime',
            'edited_at' => 'datetime',
            'deleted_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Conversation, $this> */
    public function conversation(): BelongsTo
    {
        return $this->belongsTo(Conversation::class);
    }

    /** @return BelongsTo<User, $this> */
    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /** @return BelongsTo<Message, $this> */
    public function parent(): BelongsTo
    {
        return $this->belongsTo(Message::class, 'parent_id');
    }

    /** @return MorphTo<Model, $this> */
    public function subject(): MorphTo
    {
        return $this->morphTo();
    }

    /** @return HasMany<MessageAttachment, $this> */
    public function attachments(): HasMany
    {
        return $this->hasMany(MessageAttachment::class);
    }

    /** @return HasMany<MessageReaction, $this> */
    public function reactions(): HasMany
    {
        return $this->hasMany(MessageReaction::class);
    }

    /** @return HasMany<MessageRevision, $this> */
    public function revisions(): HasMany
    {
        return $this->hasMany(MessageRevision::class)->latest('id');
    }

    /** @return HasMany<MessageMention, $this> */
    public function mentions(): HasMany
    {
        return $this->hasMany(MessageMention::class);
    }

    /** @return HasMany<MessageReport, $this> */
    public function reports(): HasMany
    {
        return $this->hasMany(MessageReport::class);
    }

    public function isDeleted(): bool
    {
        return $this->deleted_at !== null;
    }

    /** @param  Builder<Message>  $query */
    public function scopeVisible(Builder $query): void
    {
        $query->whereNull('deleted_at');
    }
}
