<?php

namespace App\Policies;

use App\Models\Submission;
use App\Models\User;

class SubmissionPolicy
{
    public function view(User $actor, Submission $submission): bool
    {
        return $submission->submittable->isVisibleTo($actor);
    }

    /**
     * Mentees never validate their own work: the submitter is excluded and only
     * authorized mentors (project lead / active mentor) can review.
     */
    public function review(User $actor, Submission $submission): bool
    {
        return $actor->id !== $submission->submitted_by
            && $submission->submittable->canBeReviewedBy($actor);
    }
}
