<?php

namespace App\Actions\Onboarding;

use App\Enums\OnboardingStepMode;
use App\Enums\Role;
use App\Models\MenteeOnboarding;
use App\Models\OnboardingStepCompletion;
use App\Models\User;
use App\Services\Mentorship\OnboardingProgress;
use App\Services\Notifications\MentorshipNotifications;
use Illuminate\Support\Collection;

/**
 * Records automatic steps observed on platform records, notifies the mentor about completed
 * required steps and, once, when the onboarding is ready for approval. Idempotent: completions
 * are unique per step and notifications carry event keys.
 */
class SyncOnboarding
{
    public function __construct(protected OnboardingProgress $progress, protected MentorshipNotifications $notifications) {}

    /**
     * @param  ?Collection<int, User>  $mentees  default: every active mentee with an incomplete onboarding
     */
    public function handle(?Collection $mentees = null): int
    {
        $mentees ??= User::role(Role::Mentee->value)->active()
            ->whereDoesntHave('onboarding', fn ($q) => $q->whereNotNull('completed_at'))
            ->with('onboarding')->get();
        $recorded = 0;

        foreach ($mentees->chunk(200) as $chunk) {
            foreach ($this->progress->summaries($chunk) as $summary) {
                /** @var MenteeOnboarding $onboarding */
                $onboarding = $summary['onboarding'];
                if ($onboarding->isCompleted()) {
                    continue;
                }

                $onboarding->setRelation('mentee', $chunk->firstWhere('id', $onboarding->mentee_id));

                foreach ($summary['rows'] as $row) {
                    if ($row['done'] && ! $row['recorded'] && $row['step']->mode === OnboardingStepMode::Automatic) {
                        $created = OnboardingStepCompletion::insertOrIgnore([
                            'mentee_onboarding_id' => $onboarding->id, 'onboarding_step_id' => $row['step']->id,
                            'completed_at' => now(), 'created_at' => now(), 'updated_at' => now(),
                        ]);
                        $recorded += $created;

                        if ($created && $row['applicable'] && $row['step']->is_required) {
                            $this->notifications->onboardingStepCompleted($onboarding, $row['step'], null);
                        }
                    }
                }

                if ($summary['ready']) {
                    $this->notifications->onboardingReady($onboarding);
                }
            }
        }

        return $recorded;
    }
}
