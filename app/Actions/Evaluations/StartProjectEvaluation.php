<?php

namespace App\Actions\Evaluations;

use App\Enums\EvaluationStatus;
use App\Enums\ProjectRole;
use App\Models\EvaluationTemplate;
use App\Models\Project;
use App\Models\ProjectEvaluation;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Opens a draft evaluation for a participating mentee, snapshotting the template's criteria.
 * Idempotent: an existing evaluation for the mentee and project is returned.
 */
class StartProjectEvaluation
{
    public function handle(User $actor, Project $project, User $mentee, ?EvaluationTemplate $template): ProjectEvaluation
    {
        return DB::transaction(function () use ($actor, $project, $mentee, $template) {
            $project = Project::whereKey($project->id)->lockForUpdate()->firstOrFail();

            if ($existing = $project->evaluations()->where('mentee_id', $mentee->id)->first()) {
                return $existing;
            }

            if (! $project->isOpenForEvaluation()) {
                throw ValidationException::withMessages(['evaluation' => __('Mentees are evaluated once the project is completed and before it is closed.')]);
            }

            if ($project->roleOf($mentee) !== ProjectRole::Member) {
                throw ValidationException::withMessages(['evaluation' => __('Only participating mentees can be evaluated.')]);
            }

            $template = $template?->fresh('criteria');

            if (! $template || $template->isArchived() || $template->criteria->isEmpty()) {
                throw ValidationException::withMessages(['template_id' => __('Select an available evaluation template.')]);
            }

            $evaluation = $project->evaluations()->create([
                'mentee_id' => $mentee->id,
                'evaluation_template_id' => $template->id,
                'template_name' => $template->name,
                'status' => EvaluationStatus::Draft,
                'created_by' => $actor->id,
            ]);

            foreach ($template->criteria as $criterion) {
                $evaluation->scores()->create([
                    'evaluation_criterion_id' => $criterion->id,
                    'criterion_name' => $criterion->name,
                    'weight' => $criterion->weight,
                    'position' => $criterion->position,
                ]);
            }

            return $evaluation;
        });
    }
}
