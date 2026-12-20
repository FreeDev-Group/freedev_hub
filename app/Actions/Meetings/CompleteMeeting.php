<?php

namespace App\Actions\Meetings;

use App\Enums\Attendance;
use App\Enums\MeetingStatus;
use App\Models\Meeting;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Marks a meeting that has started as held and records each participant's attendance
 * (missed meetings feed the engagement indicators).
 */
class CompleteMeeting
{
    /**
     * @param  array<int|string, string>  $attendance  participant id => attended|missed|excused
     */
    public function handle(User $actor, Meeting $meeting, array $attendance): Meeting
    {
        $data = Validator::make(['attendance' => $attendance], [
            'attendance' => ['array'],
            'attendance.*' => ['required', Rule::enum(Attendance::class)],
        ], attributes: ['attendance.*' => __('attendance')])->validate();

        return DB::transaction(function () use ($actor, $meeting, $data) {
            $locked = Meeting::whereKey($meeting->id)->lockForUpdate()->firstOrFail();
            if (! $locked->status->isUpcoming()) {
                throw ValidationException::withMessages(['attendance' => __('Only upcoming meetings can be marked as held.')]);
            }
            if ($locked->starts_at->isFuture()) {
                throw ValidationException::withMessages(['attendance' => __('A meeting can be marked as held once it has started.')]);
            }

            $participantIds = $locked->participants()->pluck('users.id');
            if ($participantIds->diff(array_map('intval', array_keys($data['attendance'] ?? [])))->isNotEmpty()) {
                throw ValidationException::withMessages(['attendance' => __('Record the attendance of every participant.')]);
            }

            foreach ($participantIds as $id) {
                $locked->participants()->updateExistingPivot($id, ['attendance' => $data['attendance'][$id]]);
            }

            $locked->forceFill(['status' => MeetingStatus::Completed, 'completed_at' => now()])->save();
            $locked->changes()->create(['user_id' => $actor->id, 'kind' => 'completed', 'created_at' => now()]);
            $meeting->setRawAttributes($locked->getAttributes(), true);

            return $meeting;
        });
    }
}
