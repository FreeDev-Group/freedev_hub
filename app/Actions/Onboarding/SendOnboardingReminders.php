<?php

namespace App\Actions\Onboarding;

use App\Enums\Role;
use App\Models\User;
use App\Services\Mentorship\OnboardingProgress;
use App\Services\Notifications\MentorshipNotifications;
use Illuminate\Support\Carbon;

/**
 * Reminds mentees of incomplete required steps after `reminder_after_days`, then once per
 * `reminder_interval_days`. The period index is part of the event key, so repeated runs on
 * the same day never send twice.
 */
class SendOnboardingReminders
{
    public function __construct(protected OnboardingProgress $progress, protected MentorshipNotifications $notifications) {}

    public function handle(?Carbon $now = null): int
    {
        $now ??= now();
        $after = max(0, (int) config('mentorship.onboarding.reminder_after_days'));
        $interval = max(1, (int) config('mentorship.onboarding.reminder_interval_days'));
        $sent = 0;

        User::role(Role::Mentee->value)->active()->whereNotNull('activated_at')
            ->whereHas('onboarding', fn ($q) => $q->whereNull('completed_at')->where('backfilled', false)->where('started_at', '<=', $now->copy()->subDays($after)))
            ->with('onboarding')
            ->chunkById(200, function ($mentees) use ($now, $after, $interval, &$sent) {
                foreach ($this->progress->summaries($mentees) as $summary) {
                    $missing = collect($summary['rows'])
                        ->filter(fn ($r) => $r['applicable'] && $r['step']->is_required && ! $r['done'])
                        ->map(fn ($r) => $r['step']->title)->values()->all();

                    if ($missing === []) {
                        continue; // only the mentor approval is left: the mentor was told.
                    }

                    $onboarding = $summary['onboarding']->setRelation('mentee', $mentees->firstWhere('id', $summary['onboarding']->mentee_id));
                    $period = intdiv((int) $onboarding->started_at->copy()->addDays($after)->diffInDays($now), $interval);
                    $this->notifications->onboardingReminder($onboarding, $period, $missing);
                    $sent++;
                }
            });

        return $sent;
    }
}
