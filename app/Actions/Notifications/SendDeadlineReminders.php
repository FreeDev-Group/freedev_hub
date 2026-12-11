<?php

namespace App\Actions\Notifications;

use App\Enums\NotificationType;
use App\Enums\WorkStatus;
use App\Mail\Design\TransactionalEmails;
use App\Models\Task;
use App\Models\TrainingAssignment;
use App\Models\User;
use App\Services\Notifications\Recipients;
use App\Services\Notifier;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Carbon;

/**
 * Reminds assignees of open tasks and training due the next day.
 * Idempotent: a reminder is sent once per item and due date.
 */
class SendDeadlineReminders
{
    public const OVERDUE_WINDOW_DAYS = 7;

    public function __construct(protected Notifier $notifier, protected Recipients $recipients) {}

    public function handle(?Carbon $today = null): int
    {
        $dueOn = ($today ?? today())->copy()->addDay()->toDateString();
        $open = [WorkStatus::Assigned, WorkStatus::InProgress, WorkStatus::ChangesRequested];
        $sent = 0;

        Task::whereDate('due_on', $dueOn)->whereIn('status', $open)->with(['assignees', 'project:id,name'])->each(function (Task $task) use ($dueOn, &$sent) {
            foreach ($task->assignees as $user) {
                $sent += $this->remind($user, "deadline:task:{$task->id}:{$dueOn}",
                    fn () => [
                        __('Due tomorrow: :title', ['title' => $task->title]),
                        __('The task ":title" in :project is due tomorrow.', ['title' => $task->title, 'project' => $task->project->name]),
                        [__('Task') => $task->title, __('Project') => $task->project->name, __('Due date') => TransactionalEmails::date($task->due_on)],
                        ['label' => __('Due tomorrow'), 'tone' => 'warning'],
                    ],
                    route('projects.show', ['project' => $task->project_id, 'task' => $task->id]));
            }
        });

        TrainingAssignment::whereDate('due_on', $dueOn)->whereIn('status', $open)->with(['mentee', 'training:id,title'])->each(function (TrainingAssignment $assignment) use ($dueOn, &$sent) {
            $sent += $this->remind($assignment->mentee, "deadline:training_assignment:{$assignment->id}:{$dueOn}",
                fn () => [
                    __('Due tomorrow: :title', ['title' => $assignment->training->title]),
                    __('The training ":title" is due tomorrow.', ['title' => $assignment->training->title]),
                    [__('Training') => $assignment->training->title, __('Due date') => TransactionalEmails::date($assignment->due_on)],
                    ['label' => __('Due tomorrow'), 'tone' => 'warning'],
                ],
                route('trainings.index', ['tab' => 'mine']));
        });

        return $sent;
    }

    /**
     * Work that became overdue during the last week: assignees and the people who review it
     * (project lead mentors, the mentee's active mentor). Once per item and due date; older
     * items are not announced, so a first run or a missed day never floods anyone.
     */
    public function overdue(?Carbon $today = null): int
    {
        $today = ($today ?? today())->copy();
        $range = [$today->copy()->subDays(self::OVERDUE_WINDOW_DAYS)->toDateString(), $today->copy()->subDay()->toDateString()];
        $open = [WorkStatus::Assigned, WorkStatus::InProgress, WorkStatus::ChangesRequested];
        $items = 0;

        Task::whereDate('due_on', '>=', $range[0])->whereDate('due_on', '<=', $range[1])->whereIn('status', $open)->with(['assignees', 'project'])->each(function (Task $task) use (&$items) {
            $items++;
            $this->notifier->send($this->recipients->taskFollowers($task), NotificationType::Overdue,
                fn () => [
                    __('Overdue: :title', ['title' => $task->title]),
                    __('The task ":title" in :project was due on :date.', ['title' => $task->title, 'project' => $task->project->name, 'date' => $task->due_on->isoFormat('ll')]),
                    [__('Task') => $task->title, __('Project') => $task->project->name, __('Due date') => TransactionalEmails::date($task->due_on)],
                    ['label' => __('Overdue'), 'tone' => 'danger'],
                ],
                route('projects.show', ['project' => $task->project_id, 'task' => $task->id]), "task:{$task->id}",
                key: "task:{$task->id}:overdue:{$task->due_on->toDateString()}",
                can: fn (User $u) => $u->can('view', $task));
        });

        TrainingAssignment::whereDate('due_on', '>=', $range[0])->whereDate('due_on', '<=', $range[1])->whereIn('status', $open)->with(['mentee', 'training:id,title'])->each(function (TrainingAssignment $assignment) use (&$items) {
            $items++;
            $mentee = $assignment->mentee;
            $this->notifier->send(collect([$mentee])->concat($this->recipients->activeMentorsOf($mentee)), NotificationType::Overdue,
                fn (User $u) => [
                    __('Overdue: :title', ['title' => $assignment->training->title]),
                    $u->is($mentee)
                        ? __('The training ":title" was due on :date.', ['title' => $assignment->training->title, 'date' => $assignment->due_on->isoFormat('ll')])
                        : __('The training ":title" assigned to :name was due on :date.', ['title' => $assignment->training->title, 'name' => $mentee->name, 'date' => $assignment->due_on->isoFormat('ll')]),
                    [__('Training') => $assignment->training->title, __('Due date') => TransactionalEmails::date($assignment->due_on)],
                    ['label' => __('Overdue'), 'tone' => 'danger'],
                ],
                fn (User $u) => $u->is($mentee) ? route('trainings.index', ['tab' => 'mine']) : $assignment->workspaceUrl(),
                "training_assignment:{$assignment->id}",
                key: "training_assignment:{$assignment->id}:overdue:{$assignment->due_on->toDateString()}",
                can: fn (User $u) => $assignment->isVisibleTo($u));
        });

        return $items;
    }

    protected function remind(User $user, string $subject, \Closure $message, string $url): int
    {
        $already = DatabaseNotification::query()
            ->whereMorphedTo('notifiable', $user)
            ->where('data->subject', $subject)
            ->exists();

        if ($already || ! $user->is_active) {
            return 0;
        }

        $this->notifier->send($user, NotificationType::DeadlineReminder, $message, $url, $subject, key: $subject);

        return 1;
    }
}
