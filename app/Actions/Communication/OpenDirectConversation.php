<?php

namespace App\Actions\Communication;

use App\Enums\ConversationType;
use App\Models\Conversation;
use App\Models\ConversationParticipant;
use App\Models\User;
use App\Services\Communication\CommunicationAccess;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;

/**
 * Returns the single direct conversation between two people, creating it when they are allowed to
 * talk (CommunicationAccess). An existing conversation is returned to its participants even when the
 * relationship ended (read-only history).
 */
class OpenDirectConversation
{
    public function __construct(protected CommunicationAccess $access) {}

    public function handle(User $from, User $to): Conversation
    {
        $key = Conversation::directKey($from->id, $to->id);
        $existing = Conversation::where('direct_key', $key)->first();

        if ($existing && $existing->participants()->where('user_id', $from->id)->exists()) {
            return $existing;
        }

        if (! $this->access->canDirectMessage($from, $to)) {
            throw new AuthorizationException(__('You cannot start a conversation with this person.'));
        }

        $limiter = "conversations:{$from->id}";
        if (RateLimiter::tooManyAttempts($limiter, (int) config('communication.rate_limits.conversations_per_hour'))) {
            throw ValidationException::withMessages(['recipient' => __('Too many new conversations. Try again later.')]);
        }
        RateLimiter::hit($limiter, 3600);

        try {
            return DB::transaction(function () use ($from, $to, $key) {
                $conversation = Conversation::create(['type' => ConversationType::Direct, 'direct_key' => $key, 'created_by' => $from->id]);
                foreach ([$from, $to] as $user) {
                    ConversationParticipant::create(['conversation_id' => $conversation->id, 'user_id' => $user->id, 'last_read_at' => now()]);
                }

                return $conversation;
            });
        } catch (UniqueConstraintViolationException) {
            return Conversation::where('direct_key', $key)->firstOrFail();
        }
    }
}
