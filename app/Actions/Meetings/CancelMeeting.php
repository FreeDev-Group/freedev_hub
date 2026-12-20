<?php

namespace App\Actions\Meetings;

use App\Enums\MeetingStatus;
use App\Models\Meeting;
use App\Models\User;
use App\Services\Notifications\MentorshipNotifications;
use App\Services\System\AuditLogger;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/** Cancelled meetings stay in the history with their reason. */
class CancelMeeting
{
    public function handle(User $actor, Meeting $meeting, string $reason): Meeting
    {
        $data = Validator::make(['reason' => $reason], ['reason' => ['required', 'string', 'max:500']], attributes: ['reason' => __('reason')])->validate();

        $cancelled = DB::transaction(function () use ($actor, $meeting, $data) {
            $locked = Meeting::whereKey($meeting->id)->lockForUpdate()->firstOrFail();
            if ($locked->status === MeetingStatus::Cancelled) {
                return false;
            }
            if (! $locked->status->isUpcoming()) {
                throw ValidationException::withMessages(['reason' => __('Only upcoming meetings can be cancelled.')]);
            }

            $locked->forceFill(['status' => MeetingStatus::Cancelled, 'cancelled_at' => now(), 'cancelled_by' => $actor->id, 'cancel_reason' => $data['reason']])->save();
            $locked->changes()->create(['user_id' => $actor->id, 'kind' => 'cancelled', 'reason' => $data['reason'], 'created_at' => now()]);
            app(AuditLogger::class)->record('meeting.cancelled', $locked, [], $actor);
            $meeting->setRawAttributes($locked->getAttributes(), true);

            return true;
        });

        if ($cancelled) {
            app(MentorshipNotifications::class)->meetingChanged($meeting, 'cancelled', $actor);
        }

        return $meeting;
    }
}
