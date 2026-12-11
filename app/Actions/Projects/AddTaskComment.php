<?php

namespace App\Actions\Projects;

use App\Models\Task;
use App\Models\TaskComment;
use App\Models\User;
use App\Services\Notifier;
use Illuminate\Support\Facades\Validator;

class AddTaskComment
{
    public function handle(User $author, Task $task, string $body): TaskComment
    {
        Validator::make(['body' => $body], ['body' => ['required', 'string', 'max:5000']])->validate();

        $comment = $task->comments()->create(['user_id' => $author->id, 'body' => $body]);

        app(Notifier::class)->taskCommented($comment, $author);

        return $comment;
    }
}
