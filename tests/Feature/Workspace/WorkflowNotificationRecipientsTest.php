<?php

namespace Tests\Feature\Workspace;

use App\Actions\Evaluations\CloseProject;
use App\Actions\Evaluations\SaveProjectEvaluation;
use App\Actions\Evaluations\StartProjectEvaluation;
use App\Actions\Mentorship\AssignMentor;
use App\Actions\Mentorship\EndMentorship;
use App\Actions\Mentorship\ReviewWeeklyReport;
use App\Actions\Mentorship\SaveDevelopmentGoal;
use App\Actions\Mentorship\SubmitWeeklyReport;
use App\Actions\Notifications\SendDeadlineReminders;
use App\Actions\Projects\AddProjectMember;
use App\Actions\Projects\AddTaskComment;
use App\Actions\Projects\RemoveProjectMember;
use App\Actions\Projects\SaveProject;
use App\Actions\Projects\SaveTask;
use App\Actions\Projects\SetTaskBlocker;
use App\Actions\Projects\ToggleMilestone;
use App\Actions\Skills\AssessCompetency;
use App\Enums\NotificationType;
use App\Enums\ProjectRole;
use App\Enums\ProjectStatus;
use App\Enums\TaskPriority;
use App\Enums\WorkStatus;
use App\Livewire\Notifications\Bell;
use App\Livewire\Notifications\Index as NotificationIndex;
use App\Livewire\Settings\Notifications as NotificationSettings;
use App\Models\AuditLog;
use App\Models\EvaluationTemplate;
use App\Models\Mentorship;
use App\Models\Milestone;
use App\Models\Project;
use App\Models\Skill;
use App\Models\Task;
use App\Models\Training;
use App\Models\TrainingAssignment;
use App\Models\User;
use App\Notifications\WorkflowNotification;
use App\Services\Notifier;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Who is notified for each workflow event: authorized, concerned people only, never the actor,
 * never inactive accounts, once per event.
 */
class WorkflowNotificationRecipientsTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $superAdmin;

    private User $lead;

    private User $mentor;

    private User $mentee;

    private User $teammate;

    private User $outsider;

    private Project $project;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::factory()->admin()->create();
        $this->superAdmin = User::factory()->superAdmin()->create();
        $this->lead = User::factory()->mentor()->create(['name' => 'Lena Lead']);
        $this->mentor = User::factory()->mentor()->create(['name' => 'Max Mentor']);
        $this->mentee = User::factory()->mentee()->create(['name' => 'Mia Mentee']);
        $this->teammate = User::factory()->mentee()->create(['name' => 'Tom Teammate']);
        $this->outsider = User::factory()->mentor()->create(['name' => 'Olga Outsider']);
        Mentorship::factory()->create(['mentor_id' => $this->mentor->id, 'mentee_id' => $this->mentee->id]);
        $this->project = Project::factory()->withLead($this->lead)->withMentees([$this->mentee, $this->teammate])->create(['name' => 'Hub API']);
    }

    /**
     * @return list<string> notification kinds received, sorted
     */
    private function kinds(User $user): array
    {
        return $user->notifications()->get()->map(fn ($n) => $n->data['kind'])->sort()->values()->all();
    }

    private function received(User $user, NotificationType $type): int
    {
        return $user->notifications()->where('data->kind', $type->value)->count();
    }

    /**
     * @param  list<User>  $expected
     */
    private function assertOnlyNotified(NotificationType $type, array $expected): void
    {
        $everyone = User::all();
        $actual = $everyone->filter(fn (User $u) => $this->received($u, $type) > 0)->pluck('id')->sort()->values()->all();

        $this->assertSame(collect($expected)->pluck('id')->sort()->values()->all(), $actual, "Recipients of {$type->value}");
    }

    private function task(array $attributes = [], ?User $assignee = null): Task
    {
        return Task::factory()->assignedTo($assignee ?? $this->mentee)->create(['project_id' => $this->project->id, 'title' => 'Build the API'] + $attributes);
    }

    // ── Account and mentorship ─────────────────────────────────────────────

    public function test_reassignment_notifies_mentee_new_mentor_and_previous_mentor_without_disclosure(): void
    {
        $newMentor = User::factory()->mentor()->create(['name' => 'Nina New']);

        app(AssignMentor::class)->handle($this->admin, $this->mentee, $newMentor);

        $this->assertOnlyNotified(NotificationType::MentorAssigned, [$this->mentee, $newMentor]);
        $this->assertOnlyNotified(NotificationType::MentorshipEnded, [$this->mentor]);
        $ended = $this->mentor->notifications()->first()->data;
        $this->assertStringNotContainsString('Nina New', $ended['title'].$ended['body']);
        $this->assertSame(route('mentees.show', $this->mentee), $newMentor->notifications()->first()->data['url']);
        $this->assertTrue(AuditLog::where('action', 'mentorships.reassigned')->where('user_id', $this->admin->id)->exists());
    }

    public function test_ending_a_mentorship_notifies_mentor_and_mentee_and_is_audited(): void
    {
        $mentorship = Mentorship::where('mentee_id', $this->mentee->id)->first();

        app(EndMentorship::class)->handle($this->admin, $mentorship, 'Programme completed');
        app(EndMentorship::class)->handle($this->admin, $mentorship->fresh(), 'Programme completed');

        $this->assertOnlyNotified(NotificationType::MentorshipEnded, [$this->mentor, $this->mentee]);
        $this->assertSame(1, $this->received($this->mentor, NotificationType::MentorshipEnded));
        $this->assertSame(1, AuditLog::where('action', 'mentorships.ended')->count());
    }

    // ── Projects and tasks ─────────────────────────────────────────────────

    public function test_new_projects_notify_administrators_only(): void
    {
        $project = app(SaveProject::class)->handle($this->lead, null, ['name' => 'Portal', 'status' => ProjectStatus::Planning->value]);

        $this->assertOnlyNotified(NotificationType::ProjectCreated, [$this->admin]);
        $this->assertSame(route('projects.show', $project), $this->admin->notifications()->first()->data['url']);
        // Oversight only: the link opens the project read-only; it grants no management right.
        $this->assertTrue($this->admin->can('view', $project));
        $this->assertFalse($this->admin->can('manage', $project));
    }

    public function test_membership_changes_notify_the_affected_person(): void
    {
        $newcomer = User::factory()->mentee()->create();

        $membership = app(AddProjectMember::class)->handle($this->lead, $this->project, $newcomer, ProjectRole::Member);
        $this->assertOnlyNotified(NotificationType::ProjectMembership, [$newcomer]);

        app(RemoveProjectMember::class)->handle($membership, $this->lead);
        $this->assertSame(2, $this->received($newcomer, NotificationType::ProjectMembership));
        // Removed members get a link they can still open.
        $this->assertSame(route('projects.index'), $newcomer->notifications()->latest()->get()->firstWhere('data.title', 'Removed from Hub API')->data['url']);
    }

    public function test_task_reassignment_notifies_new_and_previous_assignees(): void
    {
        $saveTask = fn (?Task $task, array $assignees) => app(SaveTask::class)->handle($this->lead, $this->project, $task, [
            'title' => 'Build the API', 'description' => '', 'priority' => 'medium', 'due_on' => null,
            'assignee_ids' => array_map(fn (User $u) => $u->id, $assignees),
        ]);

        $task = $saveTask(null, [$this->mentee]);
        $saveTask($task, [$this->teammate]);

        $this->assertSame(2, $this->received($this->mentee, NotificationType::TaskAssigned));
        $this->assertSame(1, $this->received($this->teammate, NotificationType::TaskAssigned));
        $this->assertSame(0, $this->lead->notifications()->count());
        $this->assertSame(0, $this->mentor->notifications()->count());
    }

    public function test_blockers_notify_followers_and_administrators_only_for_important_tasks(): void
    {
        $task = $this->task(['priority' => TaskPriority::Medium]);
        $task->assignees()->attach($this->teammate->id, ['assigned_by' => $this->lead->id]);

        app(SetTaskBlocker::class)->handle($task, 'Waiting for credentials', $this->mentee);
        // Editing the reason of a blocked task is not a new event.
        app(SetTaskBlocker::class)->handle($task->fresh(), 'Still waiting for credentials', $this->mentee);

        $this->assertOnlyNotified(NotificationType::TaskBlocker, [$this->lead, $this->teammate]);
        $this->assertSame(1, $this->received($this->lead, NotificationType::TaskBlocker));
        $this->assertTrue($this->lead->notifications()->first()->data['action_required']);

        app(SetTaskBlocker::class)->handle($task->fresh(), null, $this->lead);
        // The mentee reported the blocker (no self-notification) and is told it was cleared.
        $this->assertSame(1, $this->received($this->mentee, NotificationType::TaskBlocker));
        $this->assertSame(2, $this->received($this->teammate, NotificationType::TaskBlocker));
        $this->assertSame(1, $this->received($this->lead, NotificationType::TaskBlocker));

        $urgent = $this->task(['priority' => TaskPriority::Urgent, 'title' => 'Deploy']);
        app(SetTaskBlocker::class)->handle($urgent, 'Server down', $this->mentee);
        $this->assertSame(1, $this->received($this->admin, NotificationType::TaskBlocker));
        $this->assertSame(0, $this->superAdmin->notifications()->count());
        // The active mentor is not a project member and cannot see the task.
        $this->assertSame(0, $this->mentor->notifications()->count());
    }

    public function test_comments_notify_followers_except_the_author(): void
    {
        $task = $this->task();

        $comment = app(AddTaskComment::class)->handle($this->mentee, $task, 'Can I use Sanctum?');

        $this->assertOnlyNotified(NotificationType::TaskComment, [$this->lead]);
        $this->assertSame(route('projects.show', ['project' => $this->project->id, 'task' => $task->id]), $this->lead->notifications()->first()->data['url']);

        // Retries of the same event are ignored.
        app(Notifier::class)->taskCommented($comment, $this->mentee);
        $this->assertSame(1, $this->received($this->lead, NotificationType::TaskComment));

        app(AddTaskComment::class)->handle($this->lead, $task, 'Yes.');
        $this->assertSame(1, $this->received($this->mentee, NotificationType::TaskComment));
        $this->assertSame(0, $this->teammate->notifications()->count());
    }

    public function test_milestone_completion_and_project_closure_notify_members(): void
    {
        $milestone = Milestone::factory()->create(['project_id' => $this->project->id, 'title' => 'MVP']);

        app(ToggleMilestone::class)->handle($this->lead, $milestone);
        $this->assertOnlyNotified(NotificationType::MilestoneCompleted, [$this->mentee, $this->teammate]);

        app(ToggleMilestone::class)->handle($this->lead, $milestone->fresh()); // reopened: no notification
        $this->assertSame(1, $this->received($this->mentee, NotificationType::MilestoneCompleted));

        $this->project->update(['status' => ProjectStatus::Completed]);
        $template = EvaluationTemplate::factory()->default()->withDefaultCriteria()->create();
        foreach ([$this->mentee, $this->teammate] as $member) {
            $evaluation = app(StartProjectEvaluation::class)->handle($this->lead, $this->project, $member, $template);
            app(SaveProjectEvaluation::class)->handle($this->lead, $evaluation, [
                'scores' => $evaluation->scores()->get()->mapWithKeys(fn ($s) => [$s->id => ['score' => 7]])->all(),
                'strengths' => 'Clean code', 'weaknesses' => 'Late questions', 'recommendations' => 'Ask earlier',
            ], publish: true);
        }

        // Published evaluations: the mentee and their active mentor (who may view it).
        $this->assertOnlyNotified(NotificationType::EvaluationPublished, [$this->mentee, $this->teammate, $this->mentor]);
        $this->assertSame(1, $this->received($this->mentor, NotificationType::EvaluationPublished));

        app(CloseProject::class)->handle($this->lead, $this->project);
        app(CloseProject::class)->handle($this->lead, $this->project); // idempotent
        $this->assertOnlyNotified(NotificationType::ProjectClosed, [$this->mentee, $this->teammate, $this->admin]);
        $this->assertSame(1, $this->received($this->admin, NotificationType::ProjectClosed));
    }

    // ── Training and mentoring ─────────────────────────────────────────────

    public function test_weekly_reports_notify_the_active_mentor_then_the_mentee_once(): void
    {
        $report = app(SubmitWeeklyReport::class)->handle($this->mentee, ['accomplishments' => 'Finished the API', 'next_steps' => '', 'blockers' => '']);
        app(SubmitWeeklyReport::class)->handle($this->mentee, ['accomplishments' => 'Finished the API and tests', 'next_steps' => '', 'blockers' => '']);

        $this->assertOnlyNotified(NotificationType::WeeklyReportSubmitted, [$this->mentor]);
        $this->assertSame(1, $this->received($this->mentor, NotificationType::WeeklyReportSubmitted));
        $this->assertTrue($this->mentor->notifications()->first()->data['action_required']);

        app(ReviewWeeklyReport::class)->handle($this->mentor, $report, 'Great week');
        app(ReviewWeeklyReport::class)->handle($this->mentor, $report->fresh(), 'Great week, keep going');

        $this->assertOnlyNotified(NotificationType::WeeklyReportReviewed, [$this->mentee]);
        $this->assertSame(1, $this->received($this->mentee, NotificationType::WeeklyReportReviewed));
    }

    public function test_goals_and_assessments_notify_the_mentee(): void
    {
        $goal = app(SaveDevelopmentGoal::class)->handle($this->mentor, $this->mentee, null, ['title' => 'Learn testing', 'description' => '', 'due_on' => '', 'status' => 'open']);
        app(SaveDevelopmentGoal::class)->handle($this->mentor, $this->mentee, $goal, ['title' => 'Learn testing well', 'description' => '', 'due_on' => '', 'status' => 'in_progress']);
        app(SaveDevelopmentGoal::class)->handle($this->mentor, $this->mentee, $goal->fresh(), ['title' => 'Learn testing well', 'description' => '', 'due_on' => '', 'status' => 'achieved']);

        $this->assertSame(2, $this->received($this->mentee, NotificationType::DevelopmentGoal));
        $this->assertOnlyNotified(NotificationType::DevelopmentGoal, [$this->mentee]);

        app(AssessCompetency::class)->handle($this->mentor, $this->mentee, ['skill_id' => Skill::factory()->create()->id, 'level' => 2, 'comment' => 'Solid basics', 'evidence_url' => '']);
        $this->assertOnlyNotified(NotificationType::CompetencyAssessed, [$this->mentee]);
    }

    // ── Deadlines ──────────────────────────────────────────────────────────

    public function test_overdue_work_notifies_followers_once_within_the_window(): void
    {
        $this->task(['due_on' => today()->subDays(2), 'status' => WorkStatus::InProgress]);
        $this->task(['due_on' => today()->subDays(30), 'status' => WorkStatus::InProgress, 'title' => 'Ancient']);
        $this->task(['due_on' => today()->subDay(), 'status' => WorkStatus::Validated, 'title' => 'Done']);
        TrainingAssignment::create([
            'training_id' => Training::factory()->create()->id, 'mentee_id' => $this->mentee->id, 'assigned_by' => $this->mentor->id,
            'due_on' => today()->subDay(), 'status' => WorkStatus::Assigned,
        ]);

        $action = app(SendDeadlineReminders::class);
        $this->assertSame(2, $action->overdue());
        $action->overdue(); // next run (or retry): nothing new

        $this->assertSame(2, $this->received($this->mentee, NotificationType::Overdue)); // task + training
        $this->assertSame(1, $this->received($this->lead, NotificationType::Overdue));
        $this->assertSame(1, $this->received($this->mentor, NotificationType::Overdue));
        $this->assertSame(0, $this->admin->notifications()->count());
        $this->assertSame(0, $this->teammate->notifications()->count());
    }

    // ── Delivery rules ─────────────────────────────────────────────────────

    public function test_actor_inactive_duplicate_and_unauthorized_recipients_are_excluded(): void
    {
        $inactive = User::factory()->mentee()->inactive()->create();
        $notifier = app(Notifier::class);
        $send = fn () => $notifier->send(
            [$this->mentee, $this->mentee, $inactive, $this->lead, $this->outsider],
            NotificationType::TaskComment,
            fn () => ['Title', 'Body'],
            route('projects.show', $this->project),
            actor: $this->lead,
            key: 'test-event',
            can: fn (User $u) => $u->can('view', $this->project),
        );

        $send();
        $send(); // a retried job or repeated request

        $this->assertSame(1, $this->mentee->notifications()->count());
        $this->assertSame(0, $inactive->notifications()->count());
        $this->assertSame(0, $this->lead->notifications()->count());
        $this->assertSame(0, $this->outsider->notifications()->count());
        $this->assertSame(1, DB::table('notification_dispatches')->count());
    }

    public function test_rolled_back_transactions_send_nothing(): void
    {
        try {
            DB::transaction(function () {
                app(AddTaskComment::class)->handle($this->mentee, $this->task(), 'Hello');

                throw new \RuntimeException('Rollback');
            });
        } catch (\RuntimeException) {
        }

        $this->assertSame(0, $this->lead->notifications()->count());
        $this->assertSame(0, DB::table('notification_dispatches')->count());
    }

    public function test_preferences_are_respected_and_email_is_opt_in(): void
    {
        Notification::fake();
        $this->lead->forceFill(['notification_preferences' => [
            NotificationType::TaskComment->value => ['database' => false, 'mail' => true],
        ]])->save();

        app(AddTaskComment::class)->handle($this->mentee, $this->task(), 'Question');
        app(AddTaskComment::class)->handle($this->lead, Task::first(), 'Answer');

        Notification::assertSentTo($this->lead, WorkflowNotification::class, fn ($n, array $channels) => $channels === ['mail']);
        Notification::assertSentTo($this->mentee, WorkflowNotification::class, fn ($n, array $channels) => $channels === ['database']);
    }

    public function test_saving_preferences_keeps_other_choices_and_defaults_for_new_types(): void
    {
        $this->mentee->forceFill(['notification_preferences' => [
            NotificationType::TaskAssigned->value => ['database' => false, 'mail' => true],
            'retired_type' => ['database' => true, 'mail' => true],
        ]])->save();

        Livewire::actingAs($this->mentee)->test(NotificationSettings::class)
            ->assertSee(['Account and mentorship', 'Projects and tasks', 'Training and learning', 'Reviews and evaluations', 'Deadlines and reminders'])
            ->set('preferences.task_comment.mail', true)
            ->call('save');

        $mentee = $this->mentee->fresh();
        $this->assertFalse($mentee->wantsNotification(NotificationType::TaskAssigned, 'database'));
        $this->assertTrue($mentee->wantsNotification(NotificationType::TaskAssigned, 'mail'));
        $this->assertTrue($mentee->wantsNotification(NotificationType::TaskComment, 'mail'));
        // Types the mentee was never offered keep following defaults.
        $this->assertTrue($mentee->wantsNotification(NotificationType::ProjectCreated, 'database'));
        $this->assertFalse($mentee->wantsNotification(NotificationType::ProjectCreated, 'mail'));
        $this->assertArrayNotHasKey(NotificationType::ProjectCreated->value, $mentee->notification_preferences);
        $this->assertArrayNotHasKey('retired_type', $mentee->notification_preferences);
    }

    public function test_preferences_are_role_specific(): void
    {
        Livewire::actingAs($this->admin)->test(NotificationSettings::class)
            ->assertSee(['Mentees created by mentors', 'New projects', 'Blocked tasks'])
            ->assertDontSee('Review decisions');

        Livewire::actingAs($this->superAdmin)->test(NotificationSettings::class)
            ->assertSee('There are no workflow notifications for your role.');
    }

    public function test_messages_use_each_recipients_language(): void
    {
        $this->lead->forceFill(['locale' => 'fr'])->save();
        $this->teammate->forceFill(['locale' => 'en'])->save();
        $task = $this->task();
        $task->assignees()->attach($this->teammate->id, ['assigned_by' => $this->lead->id]);

        app(AddTaskComment::class)->handle($this->mentee, $task, 'Bonjour');

        $this->assertSame('Nouveau commentaire sur Build the API', $this->lead->notifications()->first()->data['title']);
        $this->assertSame('New comment on Build the API', $this->teammate->notifications()->first()->data['title']);
    }

    public function test_notification_links_cannot_be_opened_by_other_users(): void
    {
        app(AddTaskComment::class)->handle($this->mentee, $this->task(), 'Hello');
        $notification = $this->lead->notifications()->first();

        $this->actingAs($this->outsider)->get(route('notifications.open', $notification->id))->assertNotFound();
        $this->actingAs($this->lead)->get(route('notifications.open', $notification->id))->assertRedirect($notification->data['url']);
        $this->assertNotNull($notification->fresh()->read_at);
    }

    public function test_notification_center_filters_and_counters(): void
    {
        app(SetTaskBlocker::class)->handle($this->task(), 'Waiting', $this->mentee);
        app(AddTaskComment::class)->handle($this->mentee, Task::first(), 'Hello');

        Livewire::actingAs($this->lead)->test(Bell::class)
            ->assertSee('1 to act on')
            ->assertSee('Blocked: Build the API');

        $page = Livewire::actingAs($this->lead)->test(NotificationIndex::class)
            ->assertSee(['Blocked: Build the API', 'New comment on Build the API', 'Action required'])
            ->set('filter', 'action')
            ->assertSee('Blocked: Build the API')
            ->assertDontSee('New comment on Build the API')
            ->set('filter', 'all')
            ->set('category', 'projects')
            ->assertSee('New comment on Build the API')
            ->set('category', 'reviews')
            ->assertSee('No matching notifications');

        $id = $this->lead->notifications()->where('data->kind', NotificationType::TaskBlocker->value)->value('id');
        $page->call('markRead', $id)->assertDispatched('notifications-read');
        $this->assertSame(1, $this->lead->unreadNotifications()->count());
        $page->call('markAllRead');
        $this->assertSame(0, $this->lead->unreadNotifications()->count());
    }
}
