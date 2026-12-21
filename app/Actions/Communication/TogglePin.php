<?php

namespace App\Actions\Communication;

use App\Models\Message;
use App\Models\User;
use Illuminate\Support\Facades\Gate;

class TogglePin
{
    public function handle(User $user, Message $message): bool
    {
        Gate::forUser($user)->authorize('pin', $message);

        $pinned = $message->pinned_at === null;
        $message->forceFill(['pinned_at' => $pinned ? now() : null, 'pinned_by' => $pinned ? $user->id : null])->save();

        return $pinned;
    }
}
