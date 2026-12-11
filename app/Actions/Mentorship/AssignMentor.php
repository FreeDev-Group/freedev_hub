<?php

namespace App\Actions\Mentorship;

use App\Enums\Role;
use App\Models\Mentorship;
use App\Models\User;
use App\Services\Notifier;
use App\Services\System\AuditLogger;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Assigns a mentor to a mentee. A mentee has at most one active mentor:
 * any current assignment is ended and kept in the history.
 */
class AssignMentor
{
    public function handle(User $actor, User $mentee, User $mentor): Mentorship
    {
        if (! $mentee->is_active || ! $mentee->hasRoleEnum(Role::Mentee)) {
            throw ValidationException::withMessages(['mentee_id' => __('Select an active mentee.')]);
        }

        if (! $mentor->is_active || ! $mentor->hasRoleEnum(Role::Mentor)) {
            throw ValidationException::withMessages(['mentor_id' => __('Select an active mentor.')]);
        }

        return DB::transaction(function () use ($actor, $mentee, $mentor) {
            // Serialize concurrent assignments for the same mentee.
            User::whereKey($mentee->id)->lockForUpdate()->first();

            $current = Mentorship::active()->where('mentee_id', $mentee->id)->first();

            if ($current?->mentor_id === $mentor->id) {
                throw ValidationException::withMessages(['mentor_id' => __('This mentor is already assigned to the mentee.')]);
            }

            $current?->update([
                'ended_at' => now(),
                'ended_by' => $actor->id,
                'end_reason' => __('Reassigned to :name', ['name' => $mentor->name]),
            ]);

            $mentorship = Mentorship::create([
                'mentor_id' => $mentor->id,
                'mentee_id' => $mentee->id,
                'assigned_by' => $actor->id,
                'started_at' => now(),
            ]);

            app(AuditLogger::class)->record($current ? 'mentorships.reassigned' : 'mentorships.assigned', $mentorship, array_filter([
                'mentee_id' => $mentee->id,
                'mentor_id' => $mentor->id,
                'previous_mentor_id' => $current?->mentor_id,
            ], fn ($v) => $v !== null), $actor);

            app(Notifier::class)->mentorAssigned($mentorship->setRelations(['mentor' => $mentor, 'mentee' => $mentee]), $current, $actor);

            return $mentorship;
        });
    }
}
