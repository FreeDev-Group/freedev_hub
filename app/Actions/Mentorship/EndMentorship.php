<?php

namespace App\Actions\Mentorship;

use App\Models\Mentorship;
use App\Models\User;
use App\Services\Notifier;
use App\Services\System\AuditLogger;
use Illuminate\Support\Facades\DB;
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

        DB::transaction(function () use ($actor, $mentorship, $reason) {
            $mentorship->update([
                'ended_at' => now(),
                'ended_by' => $actor->id,
                'end_reason' => $reason,
            ]);

            app(AuditLogger::class)->record('mentorships.ended', $mentorship, [
                'mentee_id' => $mentorship->mentee_id,
                'mentor_id' => $mentorship->mentor_id,
                'reason' => $reason,
            ], $actor);

            app(Notifier::class)->mentorshipEnded($mentorship, $actor);
        });
    }
}
