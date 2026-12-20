<?php

namespace App\Actions\Meetings;

use App\Enums\EvaluationStatus;
use App\Models\MeetingReport;
use App\Models\User;
use App\Services\Notifications\MentorshipNotifications;
use App\Services\System\AuditLogger;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Publishing shares the report (never the private notes) with the participants and announces the
 * follow-up actions to their assignees.
 */
class PublishMeetingReport
{
    public function handle(User $actor, MeetingReport $report): MeetingReport
    {
        $published = DB::transaction(function () use ($actor, $report) {
            $locked = MeetingReport::whereKey($report->id)->lockForUpdate()->firstOrFail();
            if ($locked->isPublished()) {
                return false;
            }
            if (blank($locked->summary)) {
                throw ValidationException::withMessages(['summary' => __('Write a discussion summary before publishing.')]);
            }

            $locked->forceFill(['status' => EvaluationStatus::Published, 'published_at' => now()])->save();
            app(AuditLogger::class)->record('meeting_report.published', $locked, ['meeting_id' => $locked->meeting_id], $actor);
            $report->setRawAttributes($locked->getAttributes(), true);

            return true;
        });

        if ($published) {
            $notify = app(MentorshipNotifications::class);
            $report->load('meeting');
            $notify->meetingReportPublished($report, $actor);
            $report->meeting->actionItems()->open()->with(['assignee', 'meeting'])->get()
                ->each(fn ($item) => $notify->actionItemAssigned($item, $actor));
        }

        return $report;
    }
}
