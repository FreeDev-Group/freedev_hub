<?php

namespace App\Actions\Notifications;

use App\Enums\NotificationType;
use App\Enums\WorkStatus;
use App\Mail\Design\TransactionalEmails;
use App\Models\Task;
use App\Models\TrainingAssignment;
use App\Models\User;
use App\Services\Notifier;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Carbon;

/**
 * Reminds assignees of open tasks and training due the next day.
 * Idempotent: a reminder is sent once per item and due date.
 */
class SendDeadlineReminders
{
    public function __construct(protected Notifier $notifier) {}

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

    protected function remind(User $user, string $subject, \Closure $message, string $url): int
    {
        $already = DatabaseNotification::query()
            ->whereMorphedTo('notifiable', $user)
            ->where('data->subject', $subject)
            ->exists();

        if ($already || ! $user->is_active) {
            return 0;
        }

        $this->notifier->send($user, NotificationType::DeadlineReminder, $message, $url, $subject);

        return 1;
    }
}
