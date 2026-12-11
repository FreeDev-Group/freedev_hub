<?php

namespace App\Actions\Mentorship;

use App\Enums\Feature;
use App\Models\User;
use App\Models\WeeklyReport;
use App\Services\Notifier;
use App\Services\System\Features;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/**
 * Creates or updates the mentee's report for the current week.
 * A report can no longer be edited once the mentor has reviewed it.
 */
class SubmitWeeklyReport
{
    /**
     * @param  array<string, mixed>  $input
     */
    public function handle(User $mentee, array $input): WeeklyReport
    {
        if (! app(Features::class)->enabled(Feature::WeeklyReports)) {
            throw ValidationException::withMessages(['feedback' => __('Weekly reports are disabled.'), 'accomplishments' => __('Weekly reports are disabled.')]);
        }

        $data = Validator::make($input, [
            'accomplishments' => ['required', 'string', 'max:5000'],
            'next_steps' => ['nullable', 'string', 'max:5000'],
            'blockers' => ['nullable', 'string', 'max:5000'],
        ])->validate();

        $week = self::currentWeek();

        $report = WeeklyReport::where('mentee_id', $mentee->id)->whereDate('week_start', $week)->first()
            ?? new WeeklyReport(['mentee_id' => $mentee->id, 'week_start' => $week]);

        if ($report->isReviewed()) {
            throw ValidationException::withMessages([
                'accomplishments' => __('This report has already been reviewed by your mentor.'),
            ]);
        }

        $report->fill([
            'accomplishments' => $data['accomplishments'],
            'next_steps' => $data['next_steps'] ?: null,
            'blockers' => $data['blockers'] ?: null,
        ])->save();

        // First submission of the week only; edits before review do not notify again.
        app(Notifier::class)->weeklyReportSubmitted($report, $mentee);

        return $report;
    }

    public static function currentWeek(): CarbonImmutable
    {
        return now()->toImmutable()->startOfWeek(CarbonImmutable::MONDAY);
    }
}
