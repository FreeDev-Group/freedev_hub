<?php

namespace App\Actions\Meetings;

use App\Enums\MeetingStatus;
use App\Models\Meeting;
use App\Services\Notifications\MentorshipNotifications;
use Illuminate\Support\Carbon;

/**
 * For each upcoming meeting, the closest configured lead time that has been reached is announced
 * once per schedule (a rescheduled meeting is announced again for its new time).
 */
class SendMeetingReminders
{
    public function __construct(protected MentorshipNotifications $notifications) {}

    public function handle(?Carbon $now = null): int
    {
        $now ??= now();
        $leads = collect(config('mentorship.meetings.reminder_minutes'))->map(fn ($m) => (int) $m)->filter(fn ($m) => $m > 0)->sort()->values();
        if ($leads->isEmpty()) {
            return 0;
        }

        $sent = 0;
        Meeting::whereIn('status', MeetingStatus::upcoming())
            ->where('starts_at', '>', $now)->where('starts_at', '<=', $now->copy()->addMinutes($leads->max()))
            ->with(['participants', 'organizer'])
            ->chunkById(100, function ($meetings) use ($now, $leads, &$sent) {
                foreach ($meetings as $meeting) {
                    $minutesLeft = $now->diffInMinutes($meeting->starts_at);
                    $lead = $leads->first(fn ($l) => $minutesLeft <= $l);
                    $this->notifications->meetingReminder($meeting, $lead);
                    $sent++;
                }
            });

        return $sent;
    }
}
