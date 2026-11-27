<?php

namespace Tests\Feature\Workspace;

use App\Actions\Notifications\SendDeadlineReminders;
use App\Actions\Projects\SaveTask;
use App\Actions\Reviews\ReviewSubmission;
use App\Actions\Reviews\SubmitWork;
use App\Enums\NotificationType;
use App\Enums\ReviewDecision;
use App\Enums\WorkStatus;
use App\Livewire\Notifications\Bell;
use App\Livewire\Settings\Notifications as NotificationSettings;
use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use App\Notifications\WorkflowNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\TestCase;

class NotificationCenterTest extends TestCase
{
    use RefreshDatabase;

    private Project $project;

    private User $lead;

    private User $mentee;

    protected function setUp(): void
    {
        parent::setUp();
        $this->mentee = User::factory()->mentee()->create();
        $this->project = Project::factory()->withLead()->withMentees([$this->mentee])->create();
        $this->lead = $this->project->leads()->first();
    }

    private function saveTask(?Task $task, array $assignees): Task
    {
        return app(SaveTask::class)->handle($this->lead, $this->project, $task, [
            'title' => 'Build the API', 'description' => '', 'priority' => 'medium', 'due_on' => null,
            'assignee_ids' => array_map(fn (User $u) => $u->id, $assignees),
        ]);
    }

    public function test_only_newly_assigned_mentees_are_notified(): void
    {
        $task = $this->saveTask(null, [$this->mentee]);
        $this->saveTask($task, [$this->mentee]);

        $this->assertSame(1, $this->mentee->notifications()->count());
        $this->assertSame(0, $this->lead->notifications()->count());
        $data = $this->mentee->notifications()->first()->data;
        $this->assertSame(NotificationType::TaskAssigned->value, $data['kind']);
        $this->assertSame(route('projects.show', ['project' => $this->project->id, 'task' => $task->id]), $data['url']);
    }

    public function test_submission_notifies_reviewers_and_decision_notifies_submitter(): void
    {
        $task = Task::factory()->status(WorkStatus::InProgress)->assignedTo($this->mentee)->create(['project_id' => $this->project->id]);

        $submission = app(SubmitWork::class)->handle($this->mentee, $task, 'Done', ['https://example.com/pr/1']);
        $this->assertSame(NotificationType::WorkSubmitted->value, $this->lead->notifications()->first()->data['kind']);
        $this->assertSame(0, $this->mentee->notifications()->count());

        app(ReviewSubmission::class)->handle($this->lead, $submission, ReviewDecision::ChangesRequested, 'Add tests');
        $this->assertSame(NotificationType::SubmissionReviewed->value, $this->mentee->notifications()->first()->data['kind']);
    }

    public function test_preferences_control_channels(): void
    {
        Notification::fake();

        Livewire::actingAs($this->mentee)->test(NotificationSettings::class)
            ->set('preferences.task_assigned.database', false)
            ->set('preferences.task_assigned.mail', true)
            ->call('save');

        $this->saveTask(null, [$this->mentee->fresh()]);

        Notification::assertSentTo($this->mentee, WorkflowNotification::class,
            fn (WorkflowNotification $n, array $channels) => $channels === ['mail']);
    }

    public function test_open_marks_read_and_is_scoped_to_owner(): void
    {
        $this->saveTask(null, [$this->mentee]);
        $notification = $this->mentee->notifications()->first();

        $this->actingAs($this->lead)->get(route('notifications.open', $notification->id))->assertNotFound();

        $this->actingAs($this->mentee)->get(route('notifications.open', $notification->id))
            ->assertRedirect($notification->data['url']);
        $this->assertNotNull($notification->fresh()->read_at);
    }

    public function test_opening_a_notification_never_redirects_off_site(): void
    {
        foreach (['https://evil.example/x', '//evil.example/x', '/\\evil.example/x'] as $url) {
            $notification = $this->mentee->notifications()->create([
                'id' => (string) Str::uuid(),
                'type' => 'test',
                'data' => ['url' => $url],
            ]);

            $this->actingAs($this->mentee)->get(route('notifications.open', $notification->id))
                ->assertRedirect(route('notifications.index'));
        }
    }

    public function test_bell_counts_unread_and_marks_all_read(): void
    {
        $this->saveTask(null, [$this->mentee]);

        Livewire::actingAs($this->mentee)->test(Bell::class)
            ->assertSee('Build the API')
            ->call('markAllRead');

        $this->assertSame(0, $this->mentee->unreadNotifications()->count());
        $this->actingAs($this->mentee)->get(route('notifications.index'))->assertOk()->assertSee('Build the API');
    }

    public function test_deadline_reminders_are_sent_once(): void
    {
        Task::factory()->assignedTo($this->mentee)->create(['project_id' => $this->project->id, 'due_on' => today()->addDay(), 'status' => WorkStatus::InProgress]);
        Task::factory()->assignedTo($this->mentee)->create(['project_id' => $this->project->id, 'due_on' => today()->addDay(), 'status' => WorkStatus::Validated]);

        $this->assertSame(1, app(SendDeadlineReminders::class)->handle());
        $this->assertSame(0, app(SendDeadlineReminders::class)->handle());
        $this->assertSame(NotificationType::DeadlineReminder->value, $this->mentee->notifications()->first()->data['kind']);
    }
}
