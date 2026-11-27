<?php

namespace App\Actions\Cohorts;

use App\Enums\CohortStatus;
use App\Models\Cohort;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

class SaveCohort
{
    /**
     * @param  array<string, mixed>  $input
     */
    public function handle(?Cohort $cohort, array $input): Cohort
    {
        $data = Validator::make($input, [
            'name' => ['required', 'string', 'max:120', Rule::unique(Cohort::class)->ignore($cohort?->id)],
            'description' => ['nullable', 'string', 'max:2000'],
            'starts_on' => ['nullable', 'date'],
            'ends_on' => ['nullable', 'date', 'after_or_equal:starts_on'],
            'status' => ['required', Rule::enum(CohortStatus::class)],
        ])->validate();

        $data = array_map(fn ($value) => $value === '' ? null : $value, $data);

        $cohort ??= new Cohort;
        $cohort->fill($data)->save();

        return $cohort;
    }
}
