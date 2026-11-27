<?php

namespace App\Actions\Mentorship;

use App\Models\Mentorship;
use App\Models\User;
use Illuminate\Support\Facades\Validator;

class EndMentorship
{
    public function handle(User $actor, Mentorship $mentorship, string $reason): void
    {
        Validator::make(['reason' => $reason], [
            'reason' => ['required', 'string', 'max:255'],
        ])->validate();

        // Idempotent: ending an already ended mentorship keeps the original record.
        if (! $mentorship->isActive()) {
            return;
        }

        $mentorship->update([
            'ended_at' => now(),
            'ended_by' => $actor->id,
            'end_reason' => $reason,
        ]);
    }
}
