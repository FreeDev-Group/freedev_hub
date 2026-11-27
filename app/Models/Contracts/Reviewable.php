<?php

namespace App\Models\Contracts;

use App\Enums\WorkStatus;
use App\Models\User;
use Illuminate\Database\Eloquent\Relations\MorphMany;

/**
 * Work that goes through the review workflow (tasks and training assignments).
 *
 * @property WorkStatus $status
 */
interface Reviewable
{
    public function submissions(): MorphMany;

    /** Human title shown in the Review Center. */
    public function reviewTitle(): string;

    /** Context line, e.g. the project name or "Training". */
    public function reviewContext(): string;

    /** Whether the user may submit this work. */
    public function canBeSubmittedBy(User $user): bool;

    /** Whether the user is an authorized reviewer (submitter exclusion is checked separately). */
    public function canBeReviewedBy(User $user): bool;

    /** Whether the user may see the work and its submissions. */
    public function isVisibleTo(User $user): bool;

    public function workspaceUrl(): string;
}
