<?php

namespace App\Actions\Reviews;

use App\Enums\ReviewDecision;
use App\Enums\SubmissionStatus;
use App\Enums\WorkStatus;
use App\Models\Review;
use App\Models\Submission;
use App\Models\User;
use App\Services\Notifier;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/**
 * Records the mentor's decision on a pending submission.
 *
 * Pending review -> Validated (approved) or Changes requested (feedback required).
 * Idempotent: repeating the same decision returns the existing review.
 */
class ReviewSubmission
{
    public function handle(User $reviewer, Submission $submission, ReviewDecision $decision, ?string $feedback): Review
    {
        Validator::make(['feedback' => $feedback], [
            'feedback' => [$decision === ReviewDecision::ChangesRequested ? 'required' : 'nullable', 'string', 'max:5000'],
        ], ['feedback.required' => __('Explain what needs to change.')])->validate();

        return DB::transaction(function () use ($reviewer, $submission, $decision, $feedback) {
            $submission = Submission::whereKey($submission->id)->lockForUpdate()->firstOrFail();

            if ($existing = $submission->review()->first()) {
                if ($existing->decision === $decision) {
                    return $existing;
                }

                throw ValidationException::withMessages(['decision' => __('This submission has already been reviewed.')]);
            }

            if ($submission->submitted_by === $reviewer->id) {
                throw ValidationException::withMessages(['decision' => __('You cannot review your own work.')]);
            }

            $work = $submission->submittable()->lockForUpdate()->firstOrFail();

            if (! $work->canBeReviewedBy($reviewer)) {
                throw ValidationException::withMessages(['decision' => __('You are not authorized to review this work.')]);
            }

            $latestId = $work->submissions()->reorder()->latest('submitted_at')->latest('id')->value('id');

            if ($work->status !== WorkStatus::PendingReview || $latestId !== $submission->id) {
                throw ValidationException::withMessages(['decision' => __('This submission is no longer awaiting review.')]);
            }

            $review = $submission->review()->create([
                'reviewer_id' => $reviewer->id,
                'decision' => $decision,
                'feedback' => $feedback ?: null,
                'reviewed_at' => now(),
            ]);

            $submission->update(['status' => $decision === ReviewDecision::Approved ? SubmissionStatus::Approved : SubmissionStatus::ChangesRequested]);

            $work->forceFill([
                'status' => $decision->resultingStatus(),
                'validated_at' => $decision === ReviewDecision::Approved ? now() : null,
                'validated_by' => $decision === ReviewDecision::Approved ? $reviewer->id : null,
            ])->save();

            app(Notifier::class)->submissionReviewed($submission->setRelation('submittable', $work), $review, $reviewer);

            return $review;
        });
    }
}
