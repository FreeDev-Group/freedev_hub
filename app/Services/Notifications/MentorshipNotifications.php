<?php

namespace App\Services\Notifications;

use App\Enums\EngagementStatus;
use App\Enums\NotificationType;
use App\Enums\PlanStatus;
use App\Mail\Design\TransactionalEmails;
use App\Models\CohortObjective;
use App\Models\DevelopmentPlan;
use App\Models\DevelopmentPlanNote;
use App\Models\EngagementAlert;
use App\Models\InitialAssessment;
use App\Models\Meeting;
use App\Models\MeetingActionItem;
use App\Models\MeetingReport;
use App\Models\MenteeOnboarding;
use App\Models\OnboardingStep;
use App\Models\User;
use App\Services\Mentorship\EngagementMonitor;
use App\Services\Notifier;
use App\Support\UserTime;
use Illuminate\Support\Collection;

/**
 * Phase 11 workflow events. Everything goes through Notifier::send, so the actor, inactive accounts and
 * duplicates are dropped, each recipient's authorization is re-checked after commit, messages are
 * written in the recipient's language and event keys make every notification idempotent.
 *
 * Mentors hear about their active mentees, mentees about their own records, administrators only about
 * oversight events (completed onboarding, serious engagement alerts, achieved cohort objectives).
 */
class MentorshipNotifications
{
    public function __construct(protected Notifier $notifier, protected Recipients $recipients) {}

    protected function onboardingUrl(MenteeOnboarding $onboarding): string
    {
        return route('mentees.show', ['mentee' => $onboarding->mentee_id, 'tab' => 'onboarding']);
    }

    // ── Onboarding ─────────────────────────────────────────────────────────

    public function onboardingStepCompleted(MenteeOnboarding $onboarding, OnboardingStep $step, ?User $actor): void
    {
        $mentee = $onboarding->mentee;

        $this->notifier->send($this->recipients->activeMentorsOf($mentee), NotificationType::OnboardingProgress,
            fn () => [
                __(':name completed an onboarding step', ['name' => $mentee->name]),
                __(':name completed ":step".', ['name' => $mentee->name, 'step' => __($step->title)]),
                [__('Mentee') => $mentee->name, __('Step') => __($step->title)],
                ['label' => __('Step completed'), 'tone' => 'success'],
            ],
            $this->onboardingUrl($onboarding), "onboarding:{$onboarding->id}", $actor,
            key: "onboarding:{$onboarding->id}:step:{$step->id}",
            can: fn (User $u) => $u->can('manage', $onboarding),
            actionRequired: false);
    }

    public function onboardingReady(MenteeOnboarding $onboarding): void
    {
        $mentee = $onboarding->mentee;

        $this->notifier->send($this->recipients->activeMentorsOf($mentee), NotificationType::OnboardingProgress,
            fn () => [
                __('Onboarding ready for approval: :name', ['name' => $mentee->name]),
                __(':name completed every required onboarding step. Review and approve the onboarding.', ['name' => $mentee->name]),
                [__('Mentee') => $mentee->name],
                ['label' => __('Approval required'), 'tone' => 'warning'],
            ],
            $this->onboardingUrl($onboarding), "onboarding:{$onboarding->id}",
            key: "onboarding:{$onboarding->id}:ready",
            can: fn (User $u) => $u->can('manage', $onboarding),
            actionRequired: true);
    }

    public function onboardingCompleted(MenteeOnboarding $onboarding, User $actor): void
    {
        $mentee = $onboarding->mentee;

        $this->notifier->send(collect([$mentee])->concat($this->recipients->administrators()), NotificationType::OnboardingCompleted,
            fn (User $u) => [
                $u->is($mentee) ? __('Your onboarding is complete') : __('Onboarding completed: :name', ['name' => $mentee->name]),
                $u->is($mentee)
                    ? __(':mentor approved your onboarding. Your development plan and training continue as planned.', ['mentor' => $actor->name])
                    : __(':mentor approved the onboarding of :name.', ['mentor' => $actor->name, 'name' => $mentee->name]),
                [__('Mentee') => $mentee->name, __('Approved by') => $actor->name],
                ['label' => __('Completed'), 'tone' => 'success'],
            ],
            $this->onboardingUrl($onboarding), "onboarding:{$onboarding->id}", $actor,
            key: "onboarding:{$onboarding->id}:completed",
            can: fn (User $u) => $u->can('view', $onboarding));
    }

    /**
     * @param  list<string>  $missing  titles of the incomplete required steps
     */
    public function onboardingReminder(MenteeOnboarding $onboarding, int $period, array $missing): void
    {
        $mentee = $onboarding->mentee;

        $this->notifier->send($mentee, NotificationType::OnboardingReminder,
            fn () => [
                __('Your onboarding is not complete yet'),
                __('Remaining steps: :steps.', ['steps' => implode(', ', array_map(fn ($t) => __($t), $missing))]),
                [__('Remaining steps') => (string) count($missing)],
                ['label' => __('Incomplete'), 'tone' => 'warning'],
            ],
            $this->onboardingUrl($onboarding), "onboarding:{$onboarding->id}",
            key: "onboarding:{$onboarding->id}:reminder:{$period}");
    }

    // ── Initial assessment ─────────────────────────────────────────────────

    public function initialAssessmentPublished(InitialAssessment $assessment, User $actor): void
    {
        $this->notifier->send($assessment->mentee, NotificationType::InitialAssessmentPublished,
            fn () => [
                __('Your initial assessment is available'),
                __(':mentor published your initial competency assessment with recommendations.', ['mentor' => $actor->name]),
                [__('Mentor') => $actor->name, __('Date') => TransactionalEmails::date($assessment->assessed_on)],
                ['label' => __('Published'), 'tone' => 'success'],
            ],
            route('assessments.show', $assessment), "initial_assessment:{$assessment->id}", $actor,
            key: "initial_assessment:{$assessment->id}:published",
            can: fn (User $u) => $u->can('view', $assessment));
    }

    // ── Development plans ──────────────────────────────────────────────────

    /**
     * Status changes (activation, hold, completion) and content updates, to the mentee.
     * Updates are announced at most once per day.
     */
    public function planChanged(DevelopmentPlan $plan, User $actor, ?PlanStatus $from = null): void
    {
        $mentee = $plan->mentee;
        $status = $plan->status;
        [$title, $body, $tone] = match (true) {
            $from === PlanStatus::Draft && $status === PlanStatus::Active => [__('New development plan: :title', ['title' => $plan->title]), __(':mentor shared a development plan with you.', ['mentor' => $actor->name]), 'info'],
            $from !== null && $status === PlanStatus::Completed => [__('Development plan completed: :title', ['title' => $plan->title]), __(':mentor closed your development plan as completed.', ['mentor' => $actor->name]), 'success'],
            $from !== null => [__('Development plan :status: :title', ['status' => mb_strtolower($status->label()), 'title' => $plan->title]), __(':mentor changed the status of your development plan.', ['mentor' => $actor->name]), 'info'],
            default => [__('Development plan updated: :title', ['title' => $plan->title]), __(':mentor updated your development plan.', ['mentor' => $actor->name]), 'info'],
        };
        $key = $from !== null ? "status:{$status->value}:".now()->timestamp : 'updated:'.now()->toDateString();

        $this->notifier->send($mentee, NotificationType::DevelopmentPlan,
            fn () => [$title, $body, [__('Plan') => $plan->title, __('Status') => $status->label()], ['label' => $status->label(), 'tone' => $tone]],
            route('plans.show', $plan), "development_plan:{$plan->id}", $actor,
            key: "development_plan:{$plan->id}:{$key}",
            can: fn (User $u) => $u->can('view', $plan));
    }

    public function planNote(DevelopmentPlanNote $note, DevelopmentPlan $plan, User $actor): void
    {
        $recipients = $actor->is($plan->mentee) ? $this->recipients->activeMentorsOf($plan->mentee) : collect([$plan->mentee]);

        $this->notifier->send($recipients, NotificationType::DevelopmentPlan,
            fn () => [
                $note->kind === DevelopmentPlanNote::FEEDBACK
                    ? __('Feedback on ":title"', ['title' => $plan->title])
                    : __('New recommendation on ":title"', ['title' => $plan->title]),
                __(':name: :text', ['name' => $actor->name, 'text' => str($note->body)->limit(140)]),
                [__('Plan') => $plan->title, __('From') => $actor->name],
            ],
            route('plans.show', $plan), "development_plan:{$plan->id}", $actor,
            key: "development_plan_note:{$note->id}",
            can: fn (User $u) => $u->can('view', $plan));
    }

    // ── Meetings ───────────────────────────────────────────────────────────

    /**
     * @param  'created'|'rescheduled'|'cancelled'  $event
     * @param  ?Collection<int, User>  $only  restrict to these users (e.g. newly invited participants)
     */
    public function meetingChanged(Meeting $meeting, string $event, User $actor, ?Collection $only = null): void
    {
        $meeting->loadMissing(['participants', 'organizer']);
        $recipients = $only ?? $meeting->participants->concat([$meeting->organizer]);
        $stamp = $meeting->starts_at->getTimestamp();

        $this->notifier->send($recipients, NotificationType::MeetingScheduled,
            fn (User $u) => [
                match ($event) {
                    'created' => __('Meeting scheduled: :title', ['title' => $meeting->title]),
                    'rescheduled' => __('Meeting rescheduled: :title', ['title' => $meeting->title]),
                    'cancelled' => __('Meeting cancelled: :title', ['title' => $meeting->title]),
                },
                match ($event) {
                    'created' => __(':name invited you to a meeting on :when.', ['name' => $actor->name, 'when' => UserTime::range($meeting->starts_at, $meeting->ends_at, $u)]),
                    'rescheduled' => __('The meeting now takes place on :when.', ['when' => UserTime::range($meeting->starts_at, $meeting->ends_at, $u)]),
                    'cancelled' => $meeting->cancel_reason
                        ? __(':name cancelled the meeting: :reason', ['name' => $actor->name, 'reason' => $meeting->cancel_reason])
                        : __(':name cancelled the meeting.', ['name' => $actor->name]),
                },
                [__('Meeting') => $meeting->title, __('When') => UserTime::range($meeting->starts_at, $meeting->ends_at, $u).' ('.$u->timezoneName().')', __('Organizer') => $meeting->organizer->name],
                ['label' => match ($event) {
                    'created' => __('Scheduled'), 'rescheduled' => __('Rescheduled'), 'cancelled' => __('Cancelled'),
                }, 'tone' => $event === 'cancelled' ? 'danger' : 'info'],
            ],
            route('meetings.show', $meeting), "meeting:{$meeting->id}", $actor,
            key: "meeting:{$meeting->id}:{$event}:{$stamp}",
            can: fn (User $u) => $u->can('view', $meeting),
            actionRequired: false);
    }

    public function meetingReminder(Meeting $meeting, int $leadMinutes): void
    {
        $meeting->loadMissing(['participants', 'organizer']);
        $stamp = $meeting->starts_at->getTimestamp();

        $this->notifier->send($meeting->participants->concat([$meeting->organizer]), NotificationType::MeetingReminder,
            fn (User $u) => [
                __('Upcoming meeting: :title', ['title' => $meeting->title]),
                __('Starts :when.', ['when' => UserTime::range($meeting->starts_at, $meeting->ends_at, $u)]),
                array_filter([__('Meeting') => $meeting->title, __('When') => UserTime::range($meeting->starts_at, $meeting->ends_at, $u), __('Location') => $meeting->location]),
                ['label' => __('Reminder'), 'tone' => 'info'],
            ],
            route('meetings.show', $meeting), "meeting:{$meeting->id}",
            key: "meeting:{$meeting->id}:reminder:{$leadMinutes}:{$stamp}",
            can: fn (User $u) => $u->can('view', $meeting));
    }

    public function meetingReportPublished(MeetingReport $report, User $actor): void
    {
        $meeting = $report->meeting->loadMissing('participants');

        $this->notifier->send($meeting->participants, NotificationType::MeetingReport,
            fn () => [
                __('Meeting report: :title', ['title' => $meeting->title]),
                __(':name published the report of the meeting.', ['name' => $actor->name]),
                [__('Meeting') => $meeting->title, __('Date') => TransactionalEmails::date($meeting->starts_at)],
                ['label' => __('Published'), 'tone' => 'success'],
            ],
            route('meetings.show', $meeting), "meeting:{$meeting->id}", $actor,
            key: "meeting_report:{$report->id}:published",
            can: fn (User $u) => $u->can('viewReport', $meeting));
    }

    public function actionItemAssigned(MeetingActionItem $item, User $actor): void
    {
        $item->loadMissing(['meeting', 'assignee']);

        $this->notifier->send($item->assignee, NotificationType::ActionItemAssigned,
            fn () => [
                __('Follow-up action: :title', ['title' => $item->title]),
                $item->due_on
                    ? __(':name assigned you a follow-up action from ":meeting", due :date.', ['name' => $actor->name, 'meeting' => $item->meeting->title, 'date' => $item->due_on->isoFormat('ll')])
                    : __(':name assigned you a follow-up action from ":meeting".', ['name' => $actor->name, 'meeting' => $item->meeting->title]),
                array_filter([__('Action') => $item->title, __('Meeting') => $item->meeting->title, __('Due date') => $item->due_on ? TransactionalEmails::date($item->due_on) : null]),
            ],
            route('meetings.show', $item->meeting), "meeting_action_item:{$item->id}", $actor,
            key: "meeting_action_item:{$item->id}:assigned:{$item->assignee_id}",
            can: fn (User $u) => $u->can('viewReport', $item->meeting));
    }

    public function actionItemOverdue(MeetingActionItem $item): void
    {
        $item->loadMissing(['meeting.organizer', 'assignee']);

        $this->notifier->send(collect([$item->assignee, $item->meeting->organizer]), NotificationType::Overdue,
            fn (User $u) => [
                __('Overdue: :title', ['title' => $item->title]),
                $u->is($item->assignee)
                    ? __('The follow-up action ":title" was due on :date.', ['title' => $item->title, 'date' => $item->due_on->isoFormat('ll')])
                    : __('The follow-up action ":title" assigned to :name was due on :date.', ['title' => $item->title, 'name' => $item->assignee->name, 'date' => $item->due_on->isoFormat('ll')]),
                [__('Action') => $item->title, __('Meeting') => $item->meeting->title, __('Due date') => TransactionalEmails::date($item->due_on)],
                ['label' => __('Overdue'), 'tone' => 'danger'],
            ],
            route('meetings.show', $item->meeting), "meeting_action_item:{$item->id}",
            key: "meeting_action_item:{$item->id}:overdue:{$item->due_on->toDateString()}",
            can: fn (User $u) => $u->can('viewReport', $item->meeting));
    }

    // ── Engagement ─────────────────────────────────────────────────────────

    /**
     * The active mentor on every new or escalated alert; administrators only when a follow-up is
     * required or the mentee is inactive.
     */
    public function engagementAlert(EngagementAlert $alert): void
    {
        $mentee = $alert->mentee;
        $serious = $alert->status->severity() >= EngagementStatus::FollowUpRequired->severity();
        $recipients = $this->recipients->activeMentorsOf($mentee)->concat($serious ? $this->recipients->administrators() : []);
        $keys = collect($alert->indicators)->where('triggered', true)->pluck('key');

        $this->notifier->send($recipients, NotificationType::EngagementAlert,
            fn () => [
                __(':name: :status', ['name' => $mentee->name, 'status' => $alert->status->label()]),
                $keys->isNotEmpty() ? $keys->map(fn ($k) => EngagementMonitor::label($k))->implode(' · ') : __('Engagement indicators changed.'),
                [__('Mentee') => $mentee->name, __('Status') => $alert->status->label()],
                ['label' => $alert->status->label(), 'tone' => $serious ? 'danger' : 'warning'],
            ],
            route('engagement.index', ['mentee' => $mentee->id]), "engagement_alert:{$alert->id}",
            key: "engagement_alert:{$alert->id}:{$alert->status->value}",
            can: fn (User $u) => $u->can('handle', $alert));
    }

    // ── Cohort objectives ──────────────────────────────────────────────────

    /** @param Collection<int, User> $mentors newly responsible mentors */
    public function cohortObjectiveAssigned(CohortObjective $objective, Collection $mentors, User $actor): void
    {
        $objective->loadMissing('cohort');

        foreach ($mentors as $mentor) {
            $this->notifier->send($mentor, NotificationType::CohortObjective,
                fn () => [
                    __('Cohort objective: :title', ['title' => $objective->title]),
                    __('You are responsible for this objective of the :cohort cohort.', ['cohort' => $objective->cohort->name]),
                    array_filter([__('Objective') => $objective->title, __('Cohort') => $objective->cohort->name, __('Due date') => $objective->due_on ? TransactionalEmails::date($objective->due_on) : null]),
                ],
                route('cohort-objectives.show', $objective), "cohort_objective:{$objective->id}", $actor,
                key: "cohort_objective:{$objective->id}:mentor:{$mentor->id}",
                can: fn (User $u) => $u->can('view', $objective));
        }
    }

    public function cohortObjectiveAchieved(CohortObjective $objective, User $actor): void
    {
        $objective->loadMissing(['cohort', 'mentors']);

        $this->notifier->send($objective->mentors->concat($this->recipients->administrators()), NotificationType::CohortObjective,
            fn () => [
                __('Cohort objective achieved: :title', ['title' => $objective->title]),
                __(':name marked the objective of the :cohort cohort as achieved.', ['name' => $actor->name, 'cohort' => $objective->cohort->name]),
                [__('Objective') => $objective->title, __('Cohort') => $objective->cohort->name],
                ['label' => __('Achieved'), 'tone' => 'success'],
            ],
            route('cohort-objectives.show', $objective), "cohort_objective:{$objective->id}", $actor,
            key: "cohort_objective:{$objective->id}:achieved",
            can: fn (User $u) => $u->can('view', $objective));
    }
}
