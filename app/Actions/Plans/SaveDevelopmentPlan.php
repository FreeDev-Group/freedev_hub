<?php

namespace App\Actions\Plans;

use App\Enums\PlanStatus;
use App\Models\DevelopmentPlan;
use App\Models\InitialAssessment;
use App\Models\User;
use App\Services\Notifications\MentorshipNotifications;
use App\Services\System\AuditLogger;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Creates a plan as a draft or updates the content of an editable plan. The mentee is told about
 * updates to a shared plan at most once a day.
 */
class SaveDevelopmentPlan
{
    /**
     * @param  array<string, mixed>  $input
     */
    public function handle(User $author, User $mentee, ?DevelopmentPlan $plan, array $input): DevelopmentPlan
    {
        if ($plan && ! $plan->status->isEditable()) {
            throw ValidationException::withMessages(['title' => __('Completed and archived plans cannot be changed.')]);
        }

        $data = Validator::make($input, [
            'title' => ['required', 'string', 'max:160'],
            'description' => ['nullable', 'string', 'max:5000'],
            'short_term_objectives' => ['nullable', 'string', 'max:5000'],
            'long_term_objectives' => ['nullable', 'string', 'max:5000'],
            'success_criteria' => ['nullable', 'string', 'max:5000'],
            'recommendations' => ['nullable', 'string', 'max:5000'],
            'starts_on' => ['nullable', 'date'],
            'target_on' => ['nullable', 'date', 'after_or_equal:starts_on'],
            'initial_assessment_id' => ['nullable', 'integer', Rule::exists(InitialAssessment::class, 'id')
                ->where('mentee_id', $mentee->id)->where('status', 'published')],
        ], attributes: ['initial_assessment_id' => __('assessment'), 'target_on' => __('target date')])->validate();

        $values = collect($data)->map(fn ($v) => $v === '' ? null : $v)->all();

        return DB::transaction(function () use ($author, $mentee, $plan, $values) {
            if ($plan === null) {
                $plan = DevelopmentPlan::create([...$values, 'mentee_id' => $mentee->id, 'created_by' => $author->id, 'status' => PlanStatus::Draft]);
                app(AuditLogger::class)->record('development_plan.created', $plan, ['mentee_id' => $mentee->id], $author);

                return $plan;
            }

            $plan->fill($values);
            $changed = $plan->isDirty();
            $plan->save();

            if ($changed && $plan->status !== PlanStatus::Draft) {
                app(MentorshipNotifications::class)->planChanged($plan->loadMissing('mentee'), $author);
            }

            return $plan;
        });
    }
}
