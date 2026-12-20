<?php

namespace App\Actions\Assessments;

use App\Enums\EvaluationStatus;
use App\Models\AssessmentCriterion;
use App\Models\InitialAssessment;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Opens a draft with one row per configured criterion (names snapshotted). A mentee has at most
 * one draft at a time: starting again returns the existing draft.
 */
class StartInitialAssessment
{
    public function handle(User $assessor, User $mentee): InitialAssessment
    {
        return DB::transaction(function () use ($assessor, $mentee) {
            User::whereKey($mentee->id)->lockForUpdate()->first();

            $draft = $mentee->initialAssessments()->where('status', EvaluationStatus::Draft)->first();
            if ($draft) {
                return $draft;
            }

            $assessment = InitialAssessment::create([
                'mentee_id' => $mentee->id,
                'assessor_id' => $assessor->id,
                'status' => EvaluationStatus::Draft,
                'assessed_on' => today(),
            ]);

            AssessmentCriterion::available()->orderBy('position')->orderBy('id')->get()
                ->each(fn (AssessmentCriterion $c, int $i) => $assessment->scores()->create([
                    'assessment_criterion_id' => $c->id,
                    'skill_id' => $c->skill_id,
                    'criterion_name' => $c->name,
                    'position' => $i,
                ]));

            return $assessment;
        });
    }
}
