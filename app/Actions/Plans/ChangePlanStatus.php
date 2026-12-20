<?php

namespace App\Actions\Plans;

use App\Enums\PlanStatus;
use App\Models\DevelopmentPlan;
use App\Models\User;
use App\Services\Notifications\MentorshipNotifications;
use App\Services\System\AuditLogger;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/**
 * Lifecycle: Draft → Active ⇄ On hold → Completed → Archived (see PlanStatus::transitions()).
 * A mentee has at most one active plan; activation requires at least one item and completion a
 * closing note. Completing a plan does not validate anything: progress comes from validated work.
 */
class ChangePlanStatus
{
    public function handle(User $actor, DevelopmentPlan $plan, PlanStatus $to, ?string $note = null): DevelopmentPlan
    {
        Validator::make(['note' => $note], ['note' => [$to === PlanStatus::Completed ? 'required' : 'nullable', 'string', 'max:2000']],
            attributes: ['note' => __('closing note')])->validate();

        $from = DB::transaction(function () use ($actor, $plan, $to, $note) {
            $locked = DevelopmentPlan::whereKey($plan->id)->lockForUpdate()->firstOrFail();
            $from = $locked->status;

            if ($from === $to) {
                return null;
            }

            if (! $from->canTransitionTo($to)) {
                throw ValidationException::withMessages(['status' => __('A :from plan cannot become :to.', ['from' => mb_strtolower($from->label()), 'to' => mb_strtolower($to->label())])]);
            }

            if ($to === PlanStatus::Active) {
                if (! $locked->items()->exists()) {
                    throw ValidationException::withMessages(['status' => __('Add at least one goal, competency, training or project before activating the plan.')]);
                }
                if (DevelopmentPlan::where('mentee_id', $locked->mentee_id)->where('status', PlanStatus::Active)->whereKeyNot($locked->id)->lockForUpdate()->exists()) {
                    throw ValidationException::withMessages(['status' => __('This mentee already has an active development plan. Put it on hold or close it first.')]);
                }
            }

            $locked->forceFill(array_filter([
                'status' => $to,
                'activated_at' => $to === PlanStatus::Active ? ($locked->activated_at ?? now()) : null,
                'completed_at' => $to === PlanStatus::Completed ? now() : null,
                'completed_by' => $to === PlanStatus::Completed ? $actor->id : null,
                'closing_note' => $to === PlanStatus::Completed ? $note : null,
                'archived_at' => $to === PlanStatus::Archived ? now() : null,
            ], fn ($v) => $v !== null))->save();

            app(AuditLogger::class)->record('development_plan.status_changed', $locked, ['from' => $from->value, 'to' => $to->value], $actor);
            $plan->setRawAttributes($locked->getAttributes(), true);

            return $from;
        });

        // Archiving a draft concerns nobody else.
        if ($from !== null && ($from !== PlanStatus::Draft || $to === PlanStatus::Active)) {
            app(MentorshipNotifications::class)->planChanged($plan->loadMissing('mentee'), $actor, $from);
        }

        return $plan;
    }
}
