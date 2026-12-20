<?php

namespace App\Actions\Engagement;

use App\Enums\AlertState;
use App\Enums\EngagementStatus;
use App\Enums\Role;
use App\Models\EngagementAlert;
use App\Models\User;
use App\Services\Mentorship\EngagementMonitor;
use App\Services\Notifications\MentorshipNotifications;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/**
 * Daily follow-up pass over mentees with an active mentor. One unresolved alert per mentee
 * (unique `open_mentee_id`); an alert is raised once, escalated (and re-announced) only when the
 * status gets worse, and closed automatically when every indicator is back to normal. After a
 * mentor resolves an alert, no new alert at the same or a lower level is raised during the cooldown.
 *
 * @return array{created: int, escalated: int, resolved: int}
 */
class MonitorEngagement
{
    public function __construct(protected EngagementMonitor $monitor, protected MentorshipNotifications $notifications) {}

    public function handle(): array
    {
        $counts = ['created' => 0, 'escalated' => 0, 'resolved' => 0];
        $cooldown = now()->subDays((int) config('mentorship.engagement.alert_cooldown_days'));

        User::role(Role::Mentee->value)->active()->whereNotNull('activated_at')->whereHas('activeMentorship')
            ->chunkById(200, function ($mentees) use (&$counts, $cooldown) {
                $results = $this->monitor->assess($mentees);
                $open = EngagementAlert::whereIn('open_mentee_id', $mentees->pluck('id'))->get()->keyBy('mentee_id');
                $recent = EngagementAlert::whereIn('mentee_id', $mentees->pluck('id'))->whereNotNull('resolved_by')
                    ->where('resolved_at', '>=', $cooldown)->get()->groupBy('mentee_id');

                foreach ($mentees as $mentee) {
                    $result = $results->get($mentee->id);
                    $status = $result['status'] ?? null;
                    $alert = $open->get($mentee->id);

                    if ($status === null) {
                        continue;
                    }

                    if ($status === EngagementStatus::Active) {
                        if ($alert) {
                            $alert->update(['state' => AlertState::Resolved, 'open_mentee_id' => null, 'resolved_at' => now(), 'evaluated_at' => now(), 'indicators' => $result['indicators']]);
                            $counts['resolved']++;
                        }

                        continue;
                    }

                    if ($alert === null) {
                        $resolvedLevel = collect($recent->get($mentee->id, []))->max(fn ($a) => $a->status->severity());
                        if ($resolvedLevel !== null && $status->severity() <= $resolvedLevel) {
                            continue;
                        }

                        try {
                            $alert = DB::transaction(fn () => EngagementAlert::create([
                                'mentee_id' => $mentee->id, 'open_mentee_id' => $mentee->id, 'status' => $status, 'state' => AlertState::Open,
                                'indicators' => $result['indicators'], 'detected_at' => now(), 'evaluated_at' => now(),
                            ]));
                        } catch (UniqueConstraintViolationException) {
                            continue; // a concurrent run raised it
                        }

                        $counts['created']++;
                        $this->notifications->engagementAlert($alert->setRelation('mentee', $mentee));

                        continue;
                    }

                    $worse = $status->severity() > $alert->status->severity();
                    $alert->update(array_filter([
                        'status' => $status,
                        'indicators' => $result['indicators'],
                        'evaluated_at' => now(),
                        'state' => $worse ? AlertState::Open : null,
                    ], fn ($v) => $v !== null));

                    if ($worse) {
                        $counts['escalated']++;
                        $this->notifications->engagementAlert($alert->setRelation('mentee', $mentee));
                    }
                }
            });

        return $counts;
    }
}
