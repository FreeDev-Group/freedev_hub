<?php

namespace App\Services\Mentorship;

use App\Enums\Attendance;
use App\Enums\EngagementStatus;
use App\Enums\Feature;
use App\Enums\GoalStatus;
use App\Enums\WorkStatus;
use App\Models\DevelopmentGoal;
use App\Models\MenteeOnboarding;
use App\Models\Task;
use App\Models\TrainingAssignment;
use App\Models\User;
use App\Models\WeeklyReport;
use App\Services\System\Features;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Explainable engagement indicators computed from platform records with a fixed number of queries.
 *
 * These are follow-up signals for mentors, never competency or performance scores. GitHub activity
 * is deliberately not an input: a mentee without GitHub activity is judged on platform activity only.
 */
class EngagementMonitor
{
    /**
     * @param  Collection<int, User>  $mentees
     * @return Collection<int, array{status: ?EngagementStatus, last_activity_at: ?CarbonImmutable, indicators: list<array{key: string, label: string, value: string, triggered: bool, summary: string}>}>
     */
    public function assess(Collection $mentees): Collection
    {
        $c = config('mentorship.engagement');
        $now = CarbonImmutable::now();
        $ids = $mentees->pluck('id');

        if ($ids->isEmpty()) {
            return collect();
        }

        $activity = $this->lastActivity($ids);
        $reportWeeks = app(Features::class)->enabled(Feature::WeeklyReports) ? max(1, (int) $c['weekly_report_weeks']) : 0;
        $weeks = collect(range(1, max(1, $reportWeeks)))->map(fn ($i) => $now->startOfWeek()->subWeeks($i)->toDateString());
        // Range rather than exact dates: SQLite stores date casts as "Y-m-d 00:00:00".
        $reports = $reportWeeks ? WeeklyReport::whereIn('mentee_id', $ids)
            ->where('week_start', '>=', $weeks->last())->where('week_start', '<', $now->startOfWeek()->toDateString())
            ->get(['mentee_id', 'week_start'])->groupBy('mentee_id') : collect();

        $open = [WorkStatus::Assigned, WorkStatus::InProgress, WorkStatus::ChangesRequested];
        $overdueTasks = DB::table('task_assignments')->join('tasks', 'tasks.id', '=', 'task_assignments.task_id')
            ->whereIn('task_assignments.user_id', $ids)->whereIn('tasks.status', array_map(fn ($s) => $s->value, $open))
            ->where('tasks.due_on', '<', $now->toDateString())
            ->groupBy('task_assignments.user_id')->selectRaw('task_assignments.user_id as id, count(*) as total')->pluck('total', 'id');
        $overdueTraining = TrainingAssignment::whereIn('mentee_id', $ids)->whereIn('status', $open)->where('due_on', '<', $now->toDateString())
            ->groupBy('mentee_id')->selectRaw('mentee_id, count(*) as total')->pluck('total', 'mentee_id');
        $blockers = DB::table('task_assignments')->join('tasks', 'tasks.id', '=', 'task_assignments.task_id')
            ->whereIn('task_assignments.user_id', $ids)->whereNotNull('tasks.blocked_at')
            ->where('tasks.blocked_at', '<=', $now->subDays((int) $c['blocker_days']))
            ->where('tasks.status', '!=', WorkStatus::Validated->value)
            ->groupBy('task_assignments.user_id')->selectRaw('task_assignments.user_id as id, count(*) as total')->pluck('total', 'id');
        $staleGoals = DevelopmentGoal::whereIn('mentee_id', $ids)->whereIn('status', [GoalStatus::Open, GoalStatus::InProgress])
            ->where('updated_at', '<', $now->subDays((int) $c['goal_inactive_days']))
            ->groupBy('mentee_id')->selectRaw('mentee_id, count(*) as total')->pluck('total', 'mentee_id');
        $missed = DB::table('meeting_participants')->join('meetings', 'meetings.id', '=', 'meeting_participants.meeting_id')
            ->whereIn('meeting_participants.user_id', $ids)->where('meeting_participants.attendance', Attendance::Missed->value)
            ->where('meetings.starts_at', '>=', $now->subDays((int) $c['missed_meeting_days']))
            ->groupBy('meeting_participants.user_id')->selectRaw('meeting_participants.user_id as id, count(*) as total')->pluck('total', 'id');
        $pendingTraining = TrainingAssignment::whereIn('mentee_id', $ids)->where('status', WorkStatus::Assigned)
            ->where('created_at', '<', $now->subDays((int) $c['pending_training_days']))
            ->groupBy('mentee_id')->selectRaw('mentee_id, count(*) as total')->pluck('total', 'mentee_id');
        $onboardings = MenteeOnboarding::whereIn('mentee_id', $ids)->get()->keyBy('mentee_id');

        return $mentees->mapWithKeys(function (User $mentee) use ($c, $now, $activity, $reportWeeks, $weeks, $reports, $overdueTasks, $overdueTraining, $blockers, $staleGoals, $missed, $pendingTraining, $onboardings) {
            if ($mentee->activated_at === null) {
                return [$mentee->id => ['status' => null, 'last_activity_at' => null, 'indicators' => []]];
            }

            $last = collect([$activity->get($mentee->id), $mentee->activated_at])->filter()->map(fn ($d) => CarbonImmutable::parse($d))->max();
            $quietDays = (int) $last->diffInDays($now);
            $indicators = [];

            $indicators[] = $this->indicator('last_activity', __('Last recorded activity'), $last->diffForHumans(),
                $quietDays >= (int) $c['quiet_after_days'], __('No activity for :count days', ['count' => $quietDays]));

            if ($reportWeeks) {
                $activatedWeek = CarbonImmutable::instance($mentee->activated_at)->startOfWeek()->toDateString();
                $expected = $weeks->filter(fn ($w) => $w >= $activatedWeek);
                $submitted = collect($reports->get($mentee->id, []))->map(fn ($r) => CarbonImmutable::parse($r->week_start)->toDateString());
                $missing = $expected->diff($submitted)->count();
                $indicators[] = $this->indicator('weekly_reports', __('Missing weekly reports'), (string) $missing,
                    $expected->isNotEmpty() && $missing >= $expected->count(), trans_choice(':count weekly report missing|:count weekly reports missing', $missing));
            }

            $overdue = (int) ($overdueTasks[$mentee->id] ?? 0) + (int) ($overdueTraining[$mentee->id] ?? 0);
            $indicators[] = $this->indicator('overdue', __('Overdue assignments'), (string) $overdue, $overdue > 0, trans_choice(':count overdue assignment|:count overdue assignments', $overdue));

            $blocked = (int) ($blockers[$mentee->id] ?? 0);
            $indicators[] = $this->indicator('blockers', __('Unresolved blockers'), (string) $blocked, $blocked > 0, trans_choice(':count unresolved blocker|:count unresolved blockers', $blocked));

            $goals = (int) ($staleGoals[$mentee->id] ?? 0);
            $indicators[] = $this->indicator('inactive_goals', __('Inactive development goals'), (string) $goals, $goals > 0, trans_choice(':count goal without update|:count goals without update', $goals));

            $missedCount = (int) ($missed[$mentee->id] ?? 0);
            $indicators[] = $this->indicator('missed_meetings', __('Missed mentorship meetings'), (string) $missedCount, $missedCount > 0, trans_choice(':count missed meeting|:count missed meetings', $missedCount));

            $pending = (int) ($pendingTraining[$mentee->id] ?? 0);
            $indicators[] = $this->indicator('pending_training', __('Training not started'), (string) $pending, $pending > 0, trans_choice(':count training not started|:count trainings not started', $pending));

            $onboarding = $onboardings->get($mentee->id);
            $delayed = $onboarding?->isDelayed() ?? false;
            $indicators[] = $this->indicator('onboarding', __('Onboarding delay'), $onboarding?->isCompleted() ? __('Completed') : ($delayed ? __('Delayed') : __('On track')),
                $delayed, __('Onboarding past its expected date'));

            $signals = count(array_filter($indicators, fn ($i) => $i['triggered']));
            $status = match (true) {
                $quietDays >= (int) $c['inactive_after_days'] => EngagementStatus::Inactive,
                $signals >= (int) $c['follow_up_signals'] => EngagementStatus::FollowUpRequired,
                $signals > 0 => EngagementStatus::NeedsAttention,
                default => EngagementStatus::Active,
            };

            return [$mentee->id => ['status' => $status, 'last_activity_at' => $last, 'indicators' => $indicators]];
        });
    }

    /**
     * Latest platform activity per mentee: submissions, weekly reports, task comments, started
     * training, plan feedback, attended meetings and onboarding steps they completed.
     *
     * @param  Collection<int, int>  $ids
     * @return Collection<int, string>
     */
    protected function lastActivity(Collection $ids): Collection
    {
        $sources = [
            DB::table('submissions')->whereIn('submitted_by', $ids)->groupBy('submitted_by')->selectRaw('submitted_by as id, max(submitted_at) as at'),
            DB::table('weekly_reports')->whereIn('mentee_id', $ids)->groupBy('mentee_id')->selectRaw('mentee_id as id, max(updated_at) as at'),
            DB::table('task_comments')->whereIn('user_id', $ids)->groupBy('user_id')->selectRaw('user_id as id, max(created_at) as at'),
            DB::table('training_assignments')->whereIn('mentee_id', $ids)->whereNotNull('started_at')->groupBy('mentee_id')->selectRaw('mentee_id as id, max(started_at) as at'),
            DB::table('development_plan_notes')->whereIn('author_id', $ids)->groupBy('author_id')->selectRaw('author_id as id, max(created_at) as at'),
            DB::table('meeting_participants')->join('meetings', 'meetings.id', '=', 'meeting_participants.meeting_id')
                ->whereIn('meeting_participants.user_id', $ids)->where('meeting_participants.attendance', Attendance::Attended->value)
                ->groupBy('meeting_participants.user_id')->selectRaw('meeting_participants.user_id as id, max(meetings.starts_at) as at'),
            DB::table('onboarding_step_completions')->whereIn('completed_by', $ids)->groupBy('completed_by')->selectRaw('completed_by as id, max(completed_at) as at'),
        ];

        $latest = collect();
        foreach ($sources as $query) {
            foreach ($query->get() as $row) {
                if ($row->at !== null && ($latest->get($row->id) === null || $row->at > $latest->get($row->id))) {
                    $latest->put($row->id, $row->at);
                }
            }
        }

        return $latest;
    }

    /** Indicator name in the current locale, from the stable key stored with alerts. */
    public static function label(string $key): string
    {
        return match ($key) {
            'last_activity' => __('Last recorded activity'),
            'weekly_reports' => __('Missing weekly reports'),
            'overdue' => __('Overdue assignments'),
            'blockers' => __('Unresolved blockers'),
            'inactive_goals' => __('Inactive development goals'),
            'missed_meetings' => __('Missed mentorship meetings'),
            'pending_training' => __('Training not started'),
            'onboarding' => __('Onboarding delay'),
            default => $key,
        };
    }

    protected function indicator(string $key, string $label, string $value, bool $triggered, string $summary): array
    {
        return compact('key', 'label', 'value', 'triggered', 'summary');
    }
}
