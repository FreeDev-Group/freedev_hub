<?php

namespace App\Actions\Meetings;

use App\Enums\EvaluationStatus;
use App\Enums\MeetingStatus;
use App\Models\Meeting;
use App\Models\MeetingReport;
use App\Models\User;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/** Draft report of a held meeting (published reports are final). */
class SaveMeetingReport
{
    public const FIELDS = ['summary', 'challenges', 'progress_observations', 'mentor_feedback', 'decisions', 'recommendations'];

    /**
     * @param  array<string, ?string>  $input
     */
    public function handle(User $author, Meeting $meeting, array $input): MeetingReport
    {
        if ($meeting->status !== MeetingStatus::Completed) {
            throw ValidationException::withMessages(['summary' => __('Reports are written once the meeting has been held.')]);
        }

        $report = $meeting->report()->first();
        if ($report?->isPublished()) {
            throw ValidationException::withMessages(['summary' => __('Published reports cannot be changed.')]);
        }

        $data = Validator::make($input, array_fill_keys(self::FIELDS, ['nullable', 'string', 'max:5000']))->validate();
        $values = collect(self::FIELDS)->mapWithKeys(fn ($f) => [$f => ($data[$f] ?? null) ?: null])->all();

        return $report
            ? tap($report)->update($values)
            : $meeting->report()->create($values + ['author_id' => $author->id, 'status' => EvaluationStatus::Draft]);
    }
}
