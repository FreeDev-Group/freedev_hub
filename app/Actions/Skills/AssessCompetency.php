<?php

namespace App\Actions\Skills;

use App\Enums\CompetencyLevel;
use App\Models\Skill;
use App\Models\SkillAssessment;
use App\Models\User;
use App\Services\Notifier;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Records an explicit mentor assessment. Assessments are never edited:
 * each one is appended to the mentee's history and the latest is the current level.
 */
class AssessCompetency
{
    /**
     * @param  array<string, mixed>  $input
     */
    public function handle(User $assessor, User $mentee, array $input): SkillAssessment
    {
        $data = Validator::make($input, [
            'skill_id' => ['required', 'integer', Rule::exists(Skill::class, 'id')->whereNull('archived_at')],
            'level' => ['required', 'integer', Rule::enum(CompetencyLevel::class)],
            'comment' => ['required', 'string', 'max:2000'],
            'evidence_url' => ['nullable', 'url:http,https', 'max:2048'],
        ], attributes: ['skill_id' => __('skill')])->validate();

        if ($assessor->is($mentee)) {
            throw ValidationException::withMessages(['level' => __('You cannot assess your own competencies.')]);
        }

        $assessment = SkillAssessment::create([
            'mentee_id' => $mentee->id,
            'skill_id' => $data['skill_id'],
            'assessor_id' => $assessor->id,
            'level' => (int) $data['level'],
            'comment' => $data['comment'],
            'evidence_url' => $data['evidence_url'] ?: null,
            'assessed_at' => now(),
        ]);

        app(Notifier::class)->competencyAssessed($assessment, $assessor);

        return $assessment;
    }
}
