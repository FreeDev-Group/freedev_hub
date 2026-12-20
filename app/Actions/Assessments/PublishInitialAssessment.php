<?php

namespace App\Actions\Assessments;

use App\Enums\EvaluationStatus;
use App\Models\InitialAssessment;
use App\Models\SkillAssessment;
use App\Models\User;
use App\Services\Notifications\MentorshipNotifications;
use App\Services\System\AuditLogger;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Publishing is final. Rows tied to a catalog skill are appended to the mentee's competency
 * history (explicit mentor assessment, ADR-012), linked back to this assessment.
 */
class PublishInitialAssessment
{
    public function handle(User $assessor, InitialAssessment $assessment): InitialAssessment
    {
        if ($assessor->id === $assessment->mentee_id) {
            throw ValidationException::withMessages(['assessment' => __('You cannot assess your own competencies.')]);
        }

        $published = DB::transaction(function () use ($assessor, $assessment) {
            $locked = InitialAssessment::whereKey($assessment->id)->lockForUpdate()->firstOrFail();
            if ($locked->isPublished()) {
                return false;
            }

            $scores = $locked->scores()->get();
            $errors = [];
            if ($scores->isEmpty()) {
                $errors['scores'] = __('Add at least one criterion or skill.');
            } elseif ($scores->contains(fn ($s) => $s->level === null)) {
                $errors['scores'] = __('Set a level for every criterion and skill before publishing.');
            }
            foreach (['summary' => __('Write a summary before publishing.'), 'recommendations' => __('Write recommendations before publishing.')] as $field => $message) {
                if (blank($locked->{$field})) {
                    $errors[$field] = $message;
                }
            }
            if ($errors !== []) {
                throw ValidationException::withMessages($errors);
            }

            $locked->forceFill(['status' => EvaluationStatus::Published, 'published_at' => now(), 'assessor_id' => $assessor->id])->save();

            foreach ($scores->whereNotNull('skill_id') as $score) {
                SkillAssessment::create([
                    'mentee_id' => $locked->mentee_id,
                    'skill_id' => $score->skill_id,
                    'assessor_id' => $assessor->id,
                    'level' => $score->level->value,
                    'comment' => $score->comment ?: __('Initial assessment: :summary', ['summary' => str($locked->summary)->limit(500)]),
                    'evidence_url' => $locked->evidence_url,
                    'initial_assessment_id' => $locked->id,
                    'assessed_at' => now(),
                ]);
            }

            app(AuditLogger::class)->record('initial_assessment.published', $locked, ['mentee_id' => $locked->mentee_id], $assessor);
            $assessment->setRawAttributes($locked->getAttributes(), true);

            return true;
        });

        if ($published) {
            app(MentorshipNotifications::class)->initialAssessmentPublished($assessment->loadMissing('mentee'), $assessor);
        }

        return $assessment;
    }
}
