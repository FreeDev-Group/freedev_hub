<?php

namespace App\Actions\Onboarding;

use App\Enums\OnboardingStepMode;
use App\Models\MenteeOnboarding;
use App\Models\OnboardingStep;
use App\Models\OnboardingStepCompletion;
use App\Models\User;
use App\Services\Notifications\MentorshipNotifications;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Marks a manual step: mentee steps by the mentee, mentor steps by the active mentor.
 * Automatic steps can only be completed by the platform record they check.
 */
class CompleteOnboardingStep
{
    public function handle(User $actor, MenteeOnboarding $onboarding, OnboardingStep $step): void
    {
        $onboarding->loadMissing('mentee');
        $allowed = match ($step->mode) {
            OnboardingStepMode::Mentee => $actor->is($onboarding->mentee),
            OnboardingStepMode::Mentor => $actor->isNot($onboarding->mentee) && $actor->can('manage', $onboarding),
            OnboardingStepMode::Automatic => false,
        };

        if (! $allowed || $step->archived_at !== null || ! $step->appliesTo($onboarding)) {
            throw ValidationException::withMessages(['step' => __('You cannot complete this onboarding step.')]);
        }

        if ($onboarding->isCompleted()) {
            throw ValidationException::withMessages(['step' => __('This onboarding is already completed.')]);
        }

        $created = DB::transaction(fn () => OnboardingStepCompletion::insertOrIgnore([
            'mentee_onboarding_id' => $onboarding->id, 'onboarding_step_id' => $step->id, 'completed_by' => $actor->id,
            'completed_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]));

        if ($created && $step->is_required) {
            app(MentorshipNotifications::class)->onboardingStepCompleted($onboarding, $step, $actor);
        }

        app(SyncOnboarding::class)->handle(collect([$onboarding->mentee->setRelation('onboarding', $onboarding)]));
    }
}
