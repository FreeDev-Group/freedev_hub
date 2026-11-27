<?php

namespace App\Actions\Evaluations;

use App\Enums\EvaluationStatus;
use App\Models\ProjectEvaluation;
use App\Models\User;
use App\Services\Notifier;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/**
 * Saves a draft evaluation and optionally publishes it.
 *
 * Publishing requires every criterion to be scored and the written feedback;
 * a published evaluation is final. Publishing twice is a no-op.
 */
class SaveProjectEvaluation
{
    /**
     * @param  array{scores?: array<int|string, array{score?: int|string|null, comment?: ?string}>, strengths?: ?string, weaknesses?: ?string, recommendations?: ?string}  $input
     */
    public function handle(User $actor, ProjectEvaluation $evaluation, array $input, bool $publish = false): ProjectEvaluation
    {
        $required = $publish ? 'required' : 'nullable';

        $data = Validator::make($input, [
            'scores' => ['array'],
            'scores.*.score' => [$required, 'integer', 'between:0,10'],
            'scores.*.comment' => ['nullable', 'string', 'max:1000'],
            'strengths' => [$required, 'string', 'max:5000'],
            'weaknesses' => [$required, 'string', 'max:5000'],
            'recommendations' => [$required, 'string', 'max:5000'],
        ], [
            'scores.*.score.required' => __('Score every criterion before publishing.'),
        ], [
            'scores.*.score' => __('score'),
        ])->validate();

        return DB::transaction(function () use ($actor, $evaluation, $data, $publish) {
            $evaluation = ProjectEvaluation::whereKey($evaluation->id)->lockForUpdate()->with(['scores', 'project'])->firstOrFail();

            if ($evaluation->isPublished()) {
                if ($publish) {
                    return $evaluation;
                }

                throw ValidationException::withMessages(['evaluation' => __('Published evaluations cannot be changed.')]);
            }

            if (! $evaluation->project->isOpenForEvaluation()) {
                throw ValidationException::withMessages(['evaluation' => __('Mentees are evaluated once the project is completed and before it is closed.')]);
            }

            $input = $data['scores'] ?? [];

            foreach ($evaluation->scores as $row) {
                if ($publish && ! array_key_exists($row->id, $input)) {
                    throw ValidationException::withMessages(["scores.{$row->id}.score" => __('Score every criterion before publishing.')]);
                }

                if (array_key_exists($row->id, $input)) {
                    $score = $input[$row->id]['score'] ?? null;
                    $row->update([
                        'score' => $score === null || $score === '' ? null : (int) $score,
                        'comment' => ($input[$row->id]['comment'] ?? '') ?: null,
                    ]);
                }
            }

            $evaluation->fill([
                'strengths' => ($data['strengths'] ?? '') ?: null,
                'weaknesses' => ($data['weaknesses'] ?? '') ?: null,
                'recommendations' => ($data['recommendations'] ?? '') ?: null,
                'final_score' => ProjectEvaluation::computeScore($evaluation->scores->map(fn ($s) => ['score' => $s->score, 'weight' => $s->weight])),
            ]);

            if ($publish) {
                $evaluation->fill([
                    'status' => EvaluationStatus::Published,
                    'published_by' => $actor->id,
                    'published_at' => now(),
                ]);
            }

            $evaluation->save();

            if ($publish) {
                app(Notifier::class)->evaluationPublished($evaluation->loadMissing('mentee'), $actor);
            }

            return $evaluation;
        });
    }
}
