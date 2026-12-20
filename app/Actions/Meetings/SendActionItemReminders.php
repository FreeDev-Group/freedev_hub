<?php

namespace App\Actions\Meetings;

use App\Models\MeetingActionItem;
use App\Services\Notifications\MentorshipNotifications;
use Illuminate\Support\Carbon;

/**
 * Follow-up actions of published reports that became overdue during the configured window: the
 * assignee and the organizer are told once per due date (no flood after downtime).
 */
class SendActionItemReminders
{
    public function __construct(protected MentorshipNotifications $notifications) {}

    public function handle(?Carbon $today = null): int
    {
        $today = ($today ?? today())->copy();
        $from = $today->copy()->subDays((int) config('mentorship.action_items.overdue_window_days'))->toDateString();
        $count = 0;

        MeetingActionItem::open()->whereDate('due_on', '>=', $from)->whereDate('due_on', '<', $today->toDateString())
            ->whereHas('meeting.report', fn ($q) => $q->where('status', 'published'))
            ->with(['meeting.organizer', 'assignee'])
            ->chunkById(200, function ($items) use (&$count) {
                foreach ($items as $item) {
                    $this->notifications->actionItemOverdue($item);
                    $count++;
                }
            });

        return $count;
    }
}
