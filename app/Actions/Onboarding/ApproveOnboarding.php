<?php

namespace App\Actions\Onboarding;

use App\Models\MenteeOnboarding;
use App\Models\User;
use App\Services\Mentorship\OnboardingProgress;
use App\Services\Notifications\MentorshipNotifications;
use App\Services\System\AuditLogger;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/**
 * Final onboarding step, by the active mentor once every required step is done.
 * Completing onboarding does not validate any competency.
 */
class ApproveOnboarding
{
    public function handle(User $mentor, MenteeOnboarding $onboarding, ?string $note = null): MenteeOnboarding
    {
        Validator::make(['note' => $note], ['note' => ['nullable', 'string', 'max:2000']])->validate();
        $onboarding->loadMissing('mentee');

        $done = DB::transaction(function () use ($mentor, $onboarding, $note) {
            $locked = MenteeOnboarding::whereKey($onboarding->id)->lockForUpdate()->firstOrFail();
            if ($locked->isCompleted()) {
                return false;
            }

            $checklist = app(OnboardingProgress::class)->checklist($onboarding->mentee->setRelation('onboarding', $locked));
            if (! $checklist['ready']) {
                throw ValidationException::withMessages(['approval' => __('Every required onboarding step must be completed before approval.')]);
            }

            $locked->forceFill(['completed_at' => now(), 'completed_by' => $mentor->id, 'approval_note' => $note ?: null])->save();
            $onboarding->setRawAttributes($locked->getAttributes(), true);
            app(AuditLogger::class)->record('onboarding.approved', $onboarding->mentee, ['onboarding_id' => $onboarding->id], $mentor);

            return true;
        });

        if ($done) {
            app(MentorshipNotifications::class)->onboardingCompleted($onboarding, $mentor);
        }

        return $onboarding;
    }
}
