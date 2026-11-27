<?php

namespace App\Actions\Cohorts;

use App\Models\Cohort;
use Illuminate\Validation\ValidationException;

class DeleteCohort
{
    public function handle(Cohort $cohort): void
    {
        if ($cohort->members()->exists()) {
            throw ValidationException::withMessages([
                'cohort' => __('Only empty cohorts can be deleted. Archive it instead.'),
            ]);
        }

        $cohort->delete();
    }
}
