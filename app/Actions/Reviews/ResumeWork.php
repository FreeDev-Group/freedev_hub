<?php

namespace App\Actions\Reviews;

use App\Enums\WorkStatus;
use App\Models\Contracts\Reviewable;
use Illuminate\Database\Eloquent\Model;

/**
 * Changes requested -> In progress. Idempotent.
 */
class ResumeWork
{
    /**
     * @param  Model&Reviewable  $work
     */
    public function handle(Reviewable $work): void
    {
        if ($work->status === WorkStatus::ChangesRequested) {
            $work->forceFill(['status' => WorkStatus::InProgress])->save();
        }
    }
}
