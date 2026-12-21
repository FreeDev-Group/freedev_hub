<?php

namespace App\Actions\Communication;

use App\Models\Message;
use App\Models\MessageReaction;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class ToggleReaction
{
    public function handle(User $user, Message $message, string $emoji): bool
    {
        Gate::forUser($user)->authorize('react', $message);

        if (! in_array($emoji, MessageReaction::EMOJIS, true)) {
            throw ValidationException::withMessages(['emoji' => __('This reaction is not available.')]);
        }

        $deleted = MessageReaction::where(['message_id' => $message->id, 'user_id' => $user->id, 'emoji' => $emoji])->delete();

        if ($deleted) {
            return false;
        }

        try {
            MessageReaction::create(['message_id' => $message->id, 'user_id' => $user->id, 'emoji' => $emoji, 'created_at' => now()]);
        } catch (UniqueConstraintViolationException) {
            // Double click: already added.
        }

        return true;
    }
}
