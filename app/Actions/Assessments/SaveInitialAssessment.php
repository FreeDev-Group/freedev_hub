<?php

namespace App\Actions\Assessments;

use App\Enums\CompetencyLevel;
use App\Models\InitialAssessment;
use App\Models\Skill;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Saves a draft: general fields, a level and comment per row, and the catalog skills assessed in
 * addition to the configured criteria. Partial drafts are allowed; publishing requires every level.
 */
class SaveInitialAssessment
{
    /**
     * @param  array{assessed_on?: string, learning_objectives?: ?string, summary?: ?string, recommendations?: ?string, evidence_url?: ?string, scores?: array<int, array{level?: mixed, comment?: ?string}>, skill_ids?: list<int>}  $input
     */
    public function handle(User $assessor, InitialAssessment $assessment, array $input): InitialAssessment
    {
        if ($assessment->isPublished()) {
            throw ValidationException::withMessages(['assessment' => __('Published assessments cannot be changed.')]);
        }

        $data = Validator::make($input, [
            'assessed_on' => ['required', 'date', 'before_or_equal:today'],
            'learning_objectives' => ['nullable', 'string', 'max:5000'],
            'summary' => ['nullable', 'string', 'max:5000'],
            'recommendations' => ['nullable', 'string', 'max:5000'],
            'evidence_url' => ['nullable', 'url:http,https', 'max:2048'],
            'scores' => ['array'],
            'scores.*.level' => ['nullable', 'integer', Rule::enum(CompetencyLevel::class)],
            'scores.*.comment' => ['nullable', 'string', 'max:2000'],
            'skill_ids' => ['array', 'max:30'],
            'skill_ids.*' => ['integer', 'distinct', Rule::exists(Skill::class, 'id')->whereNull('archived_at')],
        ], attributes: ['scores.*.level' => __('level'), 'skill_ids.*' => __('skill')])->validate();

        DB::transaction(function () use ($assessment, $data) {
            $assessment->update([
                'assessed_on' => $data['assessed_on'],
                'learning_objectives' => $data['learning_objectives'] ?? null ?: null,
                'summary' => $data['summary'] ?? null ?: null,
                'recommendations' => $data['recommendations'] ?? null ?: null,
                'evidence_url' => $data['evidence_url'] ?? null ?: null,
            ]);

            $rows = $assessment->scores()->get()->keyBy('id');

            if (array_key_exists('skill_ids', $data)) {
                $wanted = collect($data['skill_ids'])->map(fn ($id) => (int) $id);
                $criterionSkills = $rows->whereNotNull('assessment_criterion_id')->pluck('skill_id')->filter();
                $extra = $rows->whereNull('assessment_criterion_id');

                $extra->reject(fn ($r) => $wanted->contains($r->skill_id))->each->delete();
                $skills = Skill::whereIn('id', $wanted->diff($extra->pluck('skill_id'))->diff($criterionSkills))->get();
                $position = (int) $rows->max('position');
                foreach ($skills as $skill) {
                    $assessment->scores()->create(['skill_id' => $skill->id, 'criterion_name' => $skill->name, 'position' => ++$position]);
                }
                $rows = $assessment->scores()->get()->keyBy('id');
            }

            foreach ($data['scores'] ?? [] as $rowId => $score) {
                $rows->get((int) $rowId)?->update([
                    'level' => isset($score['level']) && $score['level'] !== '' ? (int) $score['level'] : null,
                    'comment' => ($score['comment'] ?? null) ?: null,
                ]);
            }
        });

        return $assessment->refresh();
    }
}
