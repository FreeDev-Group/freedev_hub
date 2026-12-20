<?php

namespace App\Actions\Assessments;

use App\Models\AssessmentCriterion;
use App\Models\Skill;
use App\Models\User;
use App\Services\System\AuditLogger;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

/**
 * Configures initial assessment criteria. Changes apply to new assessments only: existing ones keep
 * their snapshotted criterion names.
 */
class SaveAssessmentCriterion
{
    /**
     * @param  array<string, mixed>  $input
     */
    public function handle(User $actor, ?AssessmentCriterion $criterion, array $input): AssessmentCriterion
    {
        $data = Validator::make($input, [
            'name' => ['required', 'string', 'max:120', Rule::unique(AssessmentCriterion::class)->ignore($criterion?->id)],
            'description' => ['nullable', 'string', 'max:2000'],
            'skill_id' => ['nullable', 'integer', Rule::exists(Skill::class, 'id')->whereNull('archived_at')],
        ], attributes: ['skill_id' => __('skill')])->validate();

        $values = ['name' => $data['name'], 'description' => ($data['description'] ?? null) ?: null, 'skill_id' => ($data['skill_id'] ?? null) ?: null];
        $criterion = $criterion ? tap($criterion)->update($values) : AssessmentCriterion::create($values + ['position' => (int) AssessmentCriterion::max('position') + 1]);
        app(AuditLogger::class)->record('assessment_criterion.saved', $criterion, ['name' => $criterion->name], $actor);

        return $criterion;
    }
}
