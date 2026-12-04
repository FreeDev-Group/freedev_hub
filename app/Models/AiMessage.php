<?php

namespace App\Models;

use App\Enums\AiMessageStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'ai_conversation_id', 'role', 'content', 'status', 'provider', 'model', 'prompt_tokens', 'completion_tokens',
    'duration_ms', 'finish_reason', 'error_code', 'cancel_requested_at', 'started_at', 'completed_at',
])]
class AiMessage extends Model
{
    use HasFactory;

    public const ROLE_USER = 'user';

    public const ROLE_ASSISTANT = 'assistant';

    protected function casts(): array
    {
        return [
            'status' => AiMessageStatus::class,
            'cancel_requested_at' => 'datetime',
            'started_at' => 'datetime',
            'completed_at' => 'datetime',
        ];
    }

    public function conversation(): BelongsTo
    {
        return $this->belongsTo(AiConversation::class, 'ai_conversation_id');
    }

    public function isAssistant(): bool
    {
        return $this->role === self::ROLE_ASSISTANT;
    }

    /**
     * Content without a reasoning block some models emit despite thinking being disabled.
     */
    public function visibleContent(): string
    {
        return trim((string) preg_replace('/<think>.*?(<\/think>|$)/s', '', $this->content));
    }
}
