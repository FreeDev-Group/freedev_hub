<?php

namespace App\Actions\Mentorship;

use App\Enums\Feature;
use App\Models\User;
use App\Models\WeeklyReport;
use App\Services\Notifier;
use App\Services\System\Features;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class ReviewWeeklyReport
{
    public function handle(User $mentor, WeeklyReport $report, string $feedback): WeeklyReport
    {
        if (! app(Features::class)->enabled(Feature::WeeklyReports)) {
            throw ValidationException::withMessages(['feedback' => __('Weekly reports are disabled.'), 'accomplishments' => __('Weekly reports are disabled.')]);
        }

        Validator::make(['feedback' => $feedback], [
            'feedback' => ['required', 'string', 'max:5000'],
        ])->validate();

        $report->update([
            'mentor_feedback' => $feedback,
            'reviewed_by' => $mentor->id,
            'reviewed_at' => $report->reviewed_at ?? now(),
        ]);

        // Once per report: edited feedback does not notify again.
        app(Notifier::class)->weeklyReportReviewed($report, $mentor);

        return $report;
    }
}
