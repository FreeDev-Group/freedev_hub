<?php

namespace App\Actions\Plans;

use App\Enums\PlanStatus;
use App\Models\DevelopmentPlan;
use App\Models\DevelopmentPlanNote;
use App\Models\User;
use App\Services\Notifications\MentorshipNotifications;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/**
 * Mentees give feedback on their shared plans; mentors add recommendations. Notes are append-only.
 */
class AddPlanNote
{
    public function handle(User $actor, DevelopmentPlan $plan, string $body): DevelopmentPlanNote
    {
        $data = Validator::make(['body' => $body], ['body' => ['required', 'string', 'max:3000']], attributes: ['body' => __('message')])->validate();

        if ($plan->status === PlanStatus::Archived) {
            throw ValidationException::withMessages(['body' => __('Archived plans cannot receive new notes.')]);
        }

        $note = $plan->notes()->create([
            'author_id' => $actor->id,
            'kind' => $actor->id === $plan->mentee_id ? DevelopmentPlanNote::FEEDBACK : DevelopmentPlanNote::RECOMMENDATION,
            'body' => $data['body'],
        ]);

        if ($plan->status !== PlanStatus::Draft) {
            app(MentorshipNotifications::class)->planNote($note, $plan->loadMissing('mentee'), $actor);
        }

        return $note;
    }
}
