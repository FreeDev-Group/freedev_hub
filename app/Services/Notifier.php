<?php

namespace App\Services;

use App\Enums\GoalStatus;
use App\Enums\NotificationType;
use App\Enums\ProjectRole;
use App\Enums\ReviewDecision;
use App\Enums\Role;
use App\Enums\TaskPriority;
use App\Mail\Design\TransactionalEmails;
use App\Models\Contracts\Reviewable;
use App\Models\DevelopmentGoal;
use App\Models\Mentorship;
use App\Models\Milestone;
use App\Models\Project;
use App\Models\ProjectEvaluation;
use App\Models\Review;
use App\Models\SkillAssessment;
use App\Models\Submission;
use App\Models\Task;
use App\Models\TaskComment;
use App\Models\TrainingAssignment;
use App\Models\User;
use App\Models\WeeklyReport;
use App\Notifications\WorkflowNotification;
use App\Services\Notifications\Recipients;
use Closure;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Support\Traits\Localizable;

/**
 * Sends workflow notifications once the surrounding transaction commits (nothing is sent
 * when it rolls back). For every event the acting user and deactivated accounts are
 * excluded, recipients are deduplicated, each recipient must be authorized to view the
 * record, the link and the message are built per recipient (in their language), and an
 * event key makes delivery idempotent across retries and repeated requests.
 *
 * Recipients come from Recipients (roles, mentorships, project membership and leads,
 * assignments); nothing is broadcast to every user.
 */
class Notifier
{
    use Localizable;

    public function __construct(protected Recipients $recipients) {}

    /**
     * @param  iterable<User>|User  $recipients
     * @param  Closure(User): array  $message  returns [title, body] or [title, body, email details, email status]
     * @param  string|Closure(User): string  $url  link to the record, per recipient when a closure
     * @param  ?string  $key  event identifier: each recipient is notified at most once per key
     * @param  ?Closure(User): bool  $can  whether the recipient may view the record (checked after commit)
     * @param  ?bool  $actionRequired  overrides NotificationType::requiresAction()
     */
    public function send(
        iterable|User $recipients,
        NotificationType $kind,
        Closure $message,
        string|Closure $url,
        ?string $subject = null,
        ?User $actor = null,
        ?string $key = null,
        ?Closure $can = null,
        ?bool $actionRequired = null,
    ): void {
        $recipients = Collection::wrap($recipients instanceof User ? [$recipients] : $recipients)
            ->filter(fn ($u) => $u instanceof User && $u->is_active && $u->id !== $actor?->id)
            ->unique('id')
            ->values();

        if ($recipients->isEmpty()) {
            return;
        }

        DB::afterCommit(function () use ($recipients, $kind, $message, $url, $subject, $key, $can, $actionRequired) {
            foreach ($recipients as $user) {
                if ($can && ! $can($user)) {
                    continue;
                }

                if ($key !== null && ! $this->claim($user, $kind, $key)) {
                    continue;
                }

                $built = $this->withLocale($user->locale ?: config('app.locale'), fn () => $message($user));
                $link = $url instanceof Closure ? $url($user) : $url;

                $user->notify(new WorkflowNotification(
                    $kind, $built[0], $built[1], $link, $subject, $built[2] ?? [], $built[3] ?? null,
                    $actionRequired ?? $kind->requiresAction(),
                ));
            }
        });
    }

    /**
     * Records the (recipient, event) pair; false when it was already notified.
     */
    protected function claim(User $user, NotificationType $kind, string $key): bool
    {
        $eventKey = Str::limit($kind->value.':'.$key, 191, '');

        return DB::table('notification_dispatches')->insertOrIgnore([
            'user_id' => $user->id,
            'event_key' => $eventKey,
            'created_at' => now(),
        ]) === 1;
    }

    // ── Account and mentorship ─────────────────────────────────────────────

    /**
     * Administrators oversee mentees created by mentors (no approval step).
     */
    public function menteeCreated(User $mentee, User $mentor): void
    {
        $this->send($this->recipients->administrators(), NotificationType::MenteeCreated,
            fn () => [
                __('New mentee: :name', ['name' => $mentee->name]),
                __(':mentor created an account for :name and is their mentor.', ['mentor' => $mentor->name, 'name' => $mentee->name]),
                [__('Mentee') => $mentee->name, __('Email address') => $mentee->email, __('Mentor') => $mentor->name],
                ['label' => __('Invitation pending'), 'tone' => 'info'],
            ],
            route('mentees.show', $mentee), "user:{$mentee->id}", $mentor,
            key: "user:{$mentee->id}",
            can: fn (User $u) => $u->can('viewMenteeProfile', $mentee));
    }

    /**
     * Invitation delivered or permanently failed: the mentee's mentor is told either way,
     * administrators only about failures (they can fix the account or the mail server).
     */
    public function invitationDelivery(User $user, bool $delivered): void
    {
        $user->loadMissing('roles');
        $isMentee = $user->hasRoleEnum(Role::Mentee);
        $mentors = $isMentee ? $this->recipients->activeMentorsOf($user) : collect();
        $recipients = $delivered ? $mentors : $mentors->concat($this->recipients->administrators());
        $stamp = ($delivered ? $user->invitation_sent_at : $user->invitation_failed_at)?->getTimestamp() ?? now()->getTimestamp();

        $this->send($recipients, NotificationType::InvitationDelivery,
            fn () => $delivered
                ? [
                    __('Invitation sent to :name', ['name' => $user->name]),
                    __('The invitation email for :name was accepted by the mail server.', ['name' => $user->name]),
                    [__('Account') => $user->name, __('Email address') => $user->email],
                    ['label' => __('Invitation sent'), 'tone' => 'success'],
                ]
                : [
                    __('Invitation not delivered: :name', ['name' => $user->name]),
                    __('The invitation email for :name could not be delivered. Check the address and resend it.', ['name' => $user->name]),
                    [__('Account') => $user->name, __('Email address') => $user->email],
                    ['label' => __('Email delivery failed'), 'tone' => 'danger'],
                ],
            fn (User $u) => $this->accountUrl($u, $user), "user:{$user->id}",
            key: "user:{$user->id}:".($delivered ? 'sent' : 'failed').":{$stamp}",
            can: fn (User $u) => $this->canSeeAccount($u, $user),
            actionRequired: ! $delivered);
    }

    public function accountActivated(User $user): void
    {
        $user->loadMissing('roles');
        $recipients = ($user->hasRoleEnum(Role::Mentee) ? $this->recipients->activeMentorsOf($user) : collect())
            ->concat($this->recipients->administrators());

        $this->send($recipients, NotificationType::AccountActivated,
            fn () => [
                __(':name activated their account', ['name' => $user->name]),
                __(':name accepted the invitation and can now sign in.', ['name' => $user->name]),
                [__('Account') => $user->name, __('Role') => $user->primaryRole()?->label()],
                ['label' => __('Active'), 'tone' => 'success'],
            ],
            fn (User $u) => $this->accountUrl($u, $user), "user:{$user->id}", $user,
            key: "user:{$user->id}:activated",
            can: fn (User $u) => $this->canSeeAccount($u, $user));
    }

    /**
     * New mentor and mentee are told; a previous mentor only learns that the mentee moved on
     * (the new mentor's identity is not disclosed to them).
     */
    public function mentorAssigned(Mentorship $mentorship, ?Mentorship $previous, User $actor): void
    {
        $mentorship->loadMissing(['mentor', 'mentee']);
        $mentor = $mentorship->mentor;
        $mentee = $mentorship->mentee;

        $this->send($mentee, NotificationType::MentorAssigned,
            fn () => [
                __('Your mentor: :name', ['name' => $mentor->name]),
                __(':name is now your mentor.', ['name' => $mentor->name]),
                [__('Mentor') => $mentor->name],
            ],
            route('progress.show'), "mentorship:{$mentorship->id}", $actor,
            key: "mentorship:{$mentorship->id}");

        $this->send($mentor, NotificationType::MentorAssigned,
            fn () => [
                __('New mentee: :name', ['name' => $mentee->name]),
                __(':name has been assigned to you as a mentee.', ['name' => $mentee->name]),
                [__('Mentee') => $mentee->name],
            ],
            route('mentees.show', $mentee), "mentorship:{$mentorship->id}", $actor,
            key: "mentorship:{$mentorship->id}",
            can: fn (User $u) => $u->can('viewMenteeProfile', $mentee));

        if ($previous) {
            $this->send($previous->loadMissing('mentor')->mentor, NotificationType::MentorshipEnded,
                fn () => [
                    __('Mentorship ended: :name', ['name' => $mentee->name]),
                    __(':name has been reassigned to another mentor.', ['name' => $mentee->name]),
                    [__('Mentee') => $mentee->name],
                ],
                route('mentees.index'), "mentorship:{$previous->id}", $actor,
                key: "mentorship:{$previous->id}:ended");
        }
    }

    public function mentorshipEnded(Mentorship $mentorship, User $actor): void
    {
        $mentorship->loadMissing(['mentor', 'mentee']);
        $mentor = $mentorship->mentor;
        $mentee = $mentorship->mentee;

        $this->send($mentor, NotificationType::MentorshipEnded,
            fn () => [
                __('Mentorship ended: :name', ['name' => $mentee->name]),
                __('You no longer mentor :name.', ['name' => $mentee->name]),
                [__('Mentee') => $mentee->name, __('Reason') => (string) $mentorship->end_reason],
            ],
            route('mentees.index'), "mentorship:{$mentorship->id}", $actor,
            key: "mentorship:{$mentorship->id}:ended");

        $this->send($mentee, NotificationType::MentorshipEnded,
            fn () => [
                __('Mentorship ended'),
                __(':name is no longer your mentor.', ['name' => $mentor->name]),
                [__('Mentor') => $mentor->name],
            ],
            route('progress.show'), "mentorship:{$mentorship->id}", $actor,
            key: "mentorship:{$mentorship->id}:ended");
    }

    // ── Projects and tasks ─────────────────────────────────────────────────

    public function projectCreated(Project $project, User $actor): void
    {
        $this->send($this->recipients->administrators(), NotificationType::ProjectCreated,
            fn () => [
                __('New project: :name', ['name' => $project->name]),
                __(':name created the project :project.', ['name' => $actor->name, 'project' => $project->name]),
                [__('Project') => $project->name, __('Lead mentor') => $actor->name, __('Due date') => TransactionalEmails::date($project->due_on)],
            ],
            route('projects.show', $project), "project:{$project->id}", $actor,
            key: "project:{$project->id}:created",
            can: fn (User $u) => $u->can('view', $project));
    }

    /**
     * @param  ?int  $membershipId  identifies the membership row (dedupe of a single change)
     */
    public function projectMembershipChanged(Project $project, User $member, ProjectRole $role, bool $added, User $actor, ?int $membershipId = null): void
    {
        $this->send($member, NotificationType::ProjectMembership,
            fn () => $added
                ? [
                    __('Added to :project', ['project' => $project->name]),
                    __(':name added you to :project as :role.', ['name' => $actor->name, 'project' => $project->name, 'role' => $role->label()]),
                    [__('Project') => $project->name, __('Role') => $role->label(), __('Added by') => $actor->name],
                ]
                : [
                    __('Removed from :project', ['project' => $project->name]),
                    __(':name removed you from :project.', ['name' => $actor->name, 'project' => $project->name]),
                    [__('Project') => $project->name],
                ],
            $added ? route('projects.show', $project) : route('projects.index'), "project:{$project->id}", $actor,
            key: "project:{$project->id}:member:{$member->id}:".($added ? 'added' : 'removed').':'.($membershipId ?? now()->getTimestamp()),
            can: $added ? fn (User $u) => $u->can('view', $project) : null,
            actionRequired: false);
    }

    /**
     * @param  Collection<int, User>|list<User>  $assignees
     */
    public function taskAssigned(Task $task, iterable $assignees, User $actor): void
    {
        $task->loadMissing('project');

        $this->send($assignees, NotificationType::TaskAssigned,
            fn () => [
                __('New task: :title', ['title' => $task->title]),
                __('You were assigned to ":title" in :project.', ['title' => $task->title, 'project' => $task->project->name]),
                [__('Task') => $task->title, __('Project') => $task->project->name, __('Priority') => $task->priority?->label(), __('Due date') => TransactionalEmails::date($task->due_on), __('Assigned by') => $actor->name],
            ],
            route('projects.show', ['project' => $task->project_id, 'task' => $task->id]), "task:{$task->id}", $actor,
            key: "task:{$task->id}:assigned:".now()->getTimestamp(),
            can: fn (User $u) => $u->can('view', $task));
    }

    /**
     * @param  Collection<int, User>|list<User>  $users
     */
    public function taskUnassigned(Task $task, iterable $users, User $actor): void
    {
        $task->loadMissing('project');

        $this->send($users, NotificationType::TaskAssigned,
            fn () => [
                __('Task reassigned: :title', ['title' => $task->title]),
                __('You are no longer assigned to ":title" in :project.', ['title' => $task->title, 'project' => $task->project->name]),
                [__('Task') => $task->title, __('Project') => $task->project->name, __('Changed by') => $actor->name],
            ],
            route('projects.show', ['project' => $task->project_id, 'task' => $task->id]), "task:{$task->id}", $actor,
            key: "task:{$task->id}:unassigned:".now()->getTimestamp(),
            can: fn (User $u) => $u->can('view', $task),
            actionRequired: false);
    }

    /**
     * Followers (assignees and lead mentors) learn about blockers; administrators only about
     * blockers on high-priority and urgent tasks.
     */
    public function taskBlockerChanged(Task $task, bool $blocked, ?User $actor): void
    {
        $task->loadMissing(['project', 'assignees']);
        $recipients = $this->recipients->taskFollowers($task);

        if ($blocked && in_array($task->priority, [TaskPriority::High, TaskPriority::Urgent], true)) {
            $recipients = $recipients->concat($this->recipients->administrators());
        }

        $this->send($recipients, NotificationType::TaskBlocker,
            fn () => $blocked
                ? [
                    __('Blocked: :title', ['title' => $task->title]),
                    __(':name reported a blocker on ":title" (:project).', ['name' => $actor?->name ?? __('Someone'), 'title' => $task->title, 'project' => $task->project->name]),
                    [__('Task') => $task->title, __('Project') => $task->project->name, __('Priority') => $task->priority?->label(), __('Blocker') => Str::limit((string) $task->blocked_reason, 600)],
                    ['label' => __('Blocked'), 'tone' => 'danger'],
                ]
                : [
                    __('Unblocked: :title', ['title' => $task->title]),
                    __('":title" (:project) is no longer blocked.', ['title' => $task->title, 'project' => $task->project->name]),
                    [__('Task') => $task->title, __('Project') => $task->project->name],
                    ['label' => __('Unblocked'), 'tone' => 'success'],
                ],
            route('projects.show', ['project' => $task->project_id, 'task' => $task->id]), "task:{$task->id}", $actor,
            key: "task:{$task->id}:".($blocked ? 'blocked:'.$task->blocked_at?->getTimestamp() : 'unblocked:'.now()->getTimestamp()),
            can: fn (User $u) => $u->can('view', $task),
            actionRequired: $blocked);
    }

    public function taskCommented(TaskComment $comment, User $author): void
    {
        $task = $comment->task()->with(['project', 'assignees'])->first();

        $this->send($this->recipients->taskFollowers($task), NotificationType::TaskComment,
            fn () => [
                __('New comment on :title', ['title' => $task->title]),
                __(':name: ":excerpt"', ['name' => $author->name, 'excerpt' => Str::limit($comment->body, 140)]),
                [__('Task') => $task->title, __('Project') => $task->project->name, __('Message') => Str::limit($comment->body, 600)],
            ],
            route('projects.show', ['project' => $task->project_id, 'task' => $task->id]), "task:{$task->id}", $author,
            key: "task_comment:{$comment->id}",
            can: fn (User $u) => $u->can('view', $task));
    }

    public function milestoneCompleted(Milestone $milestone, User $actor): void
    {
        $project = $milestone->project()->first();

        $this->send($this->recipients->projectMembers($project), NotificationType::MilestoneCompleted,
            fn () => [
                __('Milestone completed: :title', ['title' => $milestone->title]),
                __('The milestone ":title" of :project is complete.', ['title' => $milestone->title, 'project' => $project->name]),
                [__('Milestone') => $milestone->title, __('Project') => $project->name],
                ['label' => __('Completed'), 'tone' => 'success'],
            ],
            route('projects.show', ['project' => $project->id, 'tab' => 'milestones']), "milestone:{$milestone->id}", $actor,
            key: "milestone:{$milestone->id}:completed:".$milestone->completed_at?->getTimestamp(),
            can: fn (User $u) => $u->can('view', $project));
    }

    public function projectClosed(Project $project, User $actor): void
    {
        $this->send($this->recipients->projectMembers($project)->concat($this->recipients->administrators()), NotificationType::ProjectClosed,
            fn () => [
                __('Project closed: :name', ['name' => $project->name]),
                __(':name closed :project; every participating mentee has a published evaluation.', ['name' => $actor->name, 'project' => $project->name]),
                [__('Project') => $project->name, __('Closed by') => $actor->name],
                ['label' => __('Closed'), 'tone' => 'success'],
            ],
            route('projects.show', $project), "project:{$project->id}", $actor,
            key: "project:{$project->id}:closed",
            can: fn (User $u) => $u->can('view', $project));
    }

    // ── Training and mentoring ─────────────────────────────────────────────

    /**
     * @param  Collection<int, TrainingAssignment>  $assignments
     */
    public function trainingAssigned(User $mentee, Collection $assignments, User $actor): void
    {
        if ($assignments->isEmpty()) {
            return;
        }

        $first = $assignments->first()->loadMissing('training');

        $this->send($mentee, NotificationType::TrainingAssigned,
            fn () => [
                __('New training assigned'),
                $assignments->count() === 1
                    ? __(':mentor assigned you ":title".', ['mentor' => $actor->name, 'title' => $first->training->title])
                    : __(':mentor assigned you :count trainings.', ['mentor' => $actor->name, 'count' => $assignments->count()]),
                $assignments->count() === 1
                    ? [__('Training') => $first->training->title, __('Due date') => TransactionalEmails::date($first->due_on), __('Assigned by') => $actor->name]
                    : [__('Trainings') => (string) $assignments->count(), __('Assigned by') => $actor->name],
            ],
            route('trainings.index', ['tab' => 'mine']), "training_assignment:{$first->id}", $actor,
            key: "training_assignment:{$first->id}:assigned");
    }

    public function weeklyReportSubmitted(WeeklyReport $report, User $mentee): void
    {
        $this->send($this->recipients->activeMentorsOf($mentee), NotificationType::WeeklyReportSubmitted,
            fn () => [
                __('Weekly report from :name', ['name' => $mentee->name]),
                __(':name submitted the report for the week of :date.', ['name' => $mentee->name, 'date' => $report->week_start->isoFormat('ll')]),
                [__('Mentee') => $mentee->name, __('Week') => $report->week_start->isoFormat('ll'), __('Blockers') => Str::limit((string) $report->blockers, 300)],
                ['label' => __('Awaiting feedback'), 'tone' => 'info'],
            ],
            route('mentees.show', $mentee), "weekly_report:{$report->id}", $mentee,
            key: "weekly_report:{$report->id}:submitted",
            can: fn (User $u) => $u->can('review', $report));
    }

    public function weeklyReportReviewed(WeeklyReport $report, User $mentor): void
    {
        $mentee = $report->mentee()->first();

        $this->send($mentee, NotificationType::WeeklyReportReviewed,
            fn () => [
                __('Feedback on your weekly report'),
                __(':name reviewed your report for the week of :date.', ['name' => $mentor->name, 'date' => $report->week_start->isoFormat('ll')]),
                [__('Week') => $report->week_start->isoFormat('ll'), __('Mentor') => $mentor->name, __('Feedback') => Str::limit((string) $report->mentor_feedback, 600)],
            ],
            route('reports.index'), "weekly_report:{$report->id}", $mentor,
            key: "weekly_report:{$report->id}:reviewed");
    }

    public function developmentGoal(DevelopmentGoal $goal, bool $created, User $actor): void
    {
        $mentee = $goal->mentee()->first();
        $achieved = ! $created && $goal->status === GoalStatus::Achieved;

        if (! $created && ! $achieved) {
            return;
        }

        $this->send($mentee, NotificationType::DevelopmentGoal,
            fn () => $created
                ? [
                    __('New development goal: :title', ['title' => $goal->title]),
                    __(':name set a development goal for you.', ['name' => $actor->name]),
                    [__('Goal') => $goal->title, __('Due date') => TransactionalEmails::date($goal->due_on), __('Mentor') => $actor->name],
                ]
                : [
                    __('Goal achieved: :title', ['title' => $goal->title]),
                    __(':name marked your development goal as achieved.', ['name' => $actor->name]),
                    [__('Goal') => $goal->title, __('Mentor') => $actor->name],
                    ['label' => __('Achieved'), 'tone' => 'success'],
                ],
            route('progress.show'), "goal:{$goal->id}", $actor,
            key: "goal:{$goal->id}:".($created ? 'created' : 'achieved:'.$goal->achieved_at?->getTimestamp()));
    }

    // ── Reviews and evaluations ────────────────────────────────────────────

    public function workSubmitted(Submission $submission, Reviewable $work, User $submitter): void
    {
        $this->send($this->reviewersFor($work), NotificationType::WorkSubmitted,
            fn () => [
                __('Review requested: :title', ['title' => $work->reviewTitle()]),
                __(':name submitted work for review (:context).', ['name' => $submitter->name, 'context' => $work->reviewContext()]),
                [__('Work') => $work->reviewTitle(), __('Context') => $work->reviewContext(), __('Submitted by') => $submitter->name],
                ['label' => __('Pending review'), 'tone' => 'info'],
            ],
            route('reviews.show', $submission), "submission:{$submission->id}", $submitter,
            key: "submission:{$submission->id}:submitted");
    }

    public function submissionReviewed(Submission $submission, Review $review, User $reviewer): void
    {
        $work = $submission->submittable;
        $approved = $review->decision === ReviewDecision::Approved;

        $this->send($submission->submitter()->first(), NotificationType::SubmissionReviewed,
            fn () => [
                $approved ? __('Validated: :title', ['title' => $work->reviewTitle()]) : __('Changes requested: :title', ['title' => $work->reviewTitle()]),
                $approved ? __(':name validated your work.', ['name' => $reviewer->name]) : __(':name asked for changes to your work.', ['name' => $reviewer->name]),
                [__('Work') => $work->reviewTitle(), __('Reviewer') => $reviewer->name, __('Feedback') => Str::limit((string) $review->feedback, 600)],
                $approved ? ['label' => __('Validated'), 'tone' => 'success'] : ['label' => __('Changes requested'), 'tone' => 'warning'],
            ],
            $work->workspaceUrl(), "submission:{$submission->id}", $reviewer,
            key: "submission:{$submission->id}:reviewed",
            actionRequired: ! $approved);
    }

    public function competencyAssessed(SkillAssessment $assessment, User $assessor): void
    {
        $assessment->loadMissing(['mentee', 'skill']);

        $this->send($assessment->mentee, NotificationType::CompetencyAssessed,
            fn () => [
                __('Competency assessed: :skill', ['skill' => $assessment->skill->name]),
                __(':name assessed your level in :skill: :level.', ['name' => $assessor->name, 'skill' => $assessment->skill->name, 'level' => $assessment->level->label()]),
                [__('Skill') => $assessment->skill->name, __('Level') => $assessment->level->label(), __('Assessed by') => $assessor->name],
            ],
            route('progress.show'), "assessment:{$assessment->id}", $assessor,
            key: "assessment:{$assessment->id}");
    }

    /**
     * The evaluated mentee and their active mentor (who may view published evaluations).
     */
    public function evaluationPublished(ProjectEvaluation $evaluation, User $actor): void
    {
        $evaluation->loadMissing(['mentee', 'project']);
        $mentee = $evaluation->mentee;

        $this->send(collect([$mentee])->concat($this->recipients->activeMentorsOf($mentee)), NotificationType::EvaluationPublished,
            fn (User $u) => [
                __('Evaluation published: :project', ['project' => $evaluation->project->name]),
                $u->is($mentee)
                    ? __('Your evaluation for :project is available.', ['project' => $evaluation->project->name])
                    : __('The evaluation of :name for :project is available.', ['name' => $mentee->name, 'project' => $evaluation->project->name]),
                [__('Project') => $evaluation->project->name],
                ['label' => __('Published'), 'tone' => 'success'],
            ],
            route('evaluations.show', $evaluation), "evaluation:{$evaluation->id}", $actor,
            key: "evaluation:{$evaluation->id}:published",
            can: fn (User $u) => $u->can('view', $evaluation));
    }

    // ── Helpers ────────────────────────────────────────────────────────────

    /**
     * @return Collection<int, User>
     */
    protected function reviewersFor(Reviewable $work): Collection
    {
        return match (true) {
            $work instanceof Task => $this->recipients->projectLeads($work->loadMissing('project')->project)
                ->filter(fn (User $u) => $work->canBeReviewedBy($u))->values(),
            $work instanceof TrainingAssignment => $this->recipients->activeMentorsOf($work->loadMissing('mentee')->mentee)
                ->filter(fn (User $u) => $work->canBeReviewedBy($u))->values(),
            default => collect(),
        };
    }

    /**
     * Administrators manage accounts from Users; a mentor follows their mentee's profile.
     */
    protected function accountUrl(User $recipient, User $account): string
    {
        if ($recipient->can('update', $account)) {
            return route('admin.users.index', ['search' => $account->email]);
        }

        return $account->hasRoleEnum(Role::Mentee) ? route('mentees.show', $account) : route('dashboard');
    }

    protected function canSeeAccount(User $recipient, User $account): bool
    {
        return $recipient->can('update', $account)
            || ($account->hasRoleEnum(Role::Mentee) && $recipient->can('viewMenteeProfile', $account));
    }
}
