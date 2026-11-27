<?php

namespace App\Actions\Mentorship;

use App\Enums\Role;
use App\Models\Mentorship;
use App\Models\User;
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

            return Mentorship::create([
                'mentor_id' => $mentor->id,
                'mentee_id' => $mentee->id,
                'assigned_by' => $actor->id,
                'started_at' => now(),
            ]);
        });
    }
}
