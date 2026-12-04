<?php

namespace App\Models;

use App\Enums\AiMessageStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One AI request (initial or retry): provider, model, outcome, tokens and duration. No content.
 */
#[Fillable([
    'user_id', 'ai_conversation_id', 'ai_message_id', 'provider', 'model', 'status',
    'prompt_tokens', 'completion_tokens', 'duration_ms', 'error_code',
])]
class AiUsageLog extends Model
{
    protected function casts(): array
    {
        return ['status' => AiMessageStatus::class];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
