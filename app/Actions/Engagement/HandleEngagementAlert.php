<?php

namespace App\Actions\Engagement;

use App\Enums\AlertState;
use App\Models\EngagementAlert;
use App\Models\User;
use App\Services\System\AuditLogger;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/** Acknowledge (follow-up started) or resolve (with a note kept in the history). */
class HandleEngagementAlert
{
    public function acknowledge(User $actor, EngagementAlert $alert): EngagementAlert
    {
        if ($alert->state === AlertState::Open) {
            $alert->update(['state' => AlertState::Acknowledged, 'acknowledged_at' => now(), 'acknowledged_by' => $actor->id]);
        }

        return $alert;
    }

    public function resolve(User $actor, EngagementAlert $alert, string $note): EngagementAlert
    {
        $data = Validator::make(['note' => $note], ['note' => ['required', 'string', 'max:2000']], attributes: ['note' => __('follow-up note')])->validate();

        if ($alert->isResolved()) {
            throw ValidationException::withMessages(['note' => __('This alert is already resolved.')]);
        }

        $alert->update([
            'state' => AlertState::Resolved, 'open_mentee_id' => null, 'resolved_at' => now(), 'resolved_by' => $actor->id,
            'resolution_note' => $data['note'],
            'acknowledged_at' => $alert->acknowledged_at ?? now(), 'acknowledged_by' => $alert->acknowledged_by ?? $actor->id,
        ]);
        app(AuditLogger::class)->record('engagement_alert.resolved', $alert, ['mentee_id' => $alert->mentee_id], $actor);

        return $alert;
    }
}
