<?php

namespace App\Policies;

use App\Models\Task;
use App\Models\User;

class TaskPolicy
{
    public function view(User $actor, Task $task): bool
    {
        return (new ProjectPolicy)->view($actor, $task->project);
    }

    public function update(User $actor, Task $task): bool
    {
        return (new ProjectPolicy)->manage($actor, $task->project);
    }

    /**
     * Progress updates (moving, blockers, attachments): lead mentors and assignees.
     */
    public function work(User $actor, Task $task): bool
    {
        return $this->update($actor, $task) || $task->isAssignedTo($actor);
    }

    public function comment(User $actor, Task $task): bool
    {
        return $task->project->isMember($actor);
    }

    public function submit(User $actor, Task $task): bool
    {
        return $task->canBeSubmittedBy($actor);
    }
}
