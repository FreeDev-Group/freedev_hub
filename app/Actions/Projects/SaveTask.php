<?php

namespace App\Actions\Projects;

use App\Enums\ProjectRole;
use App\Enums\TaskPriority;
use App\Enums\WorkStatus;
use App\Models\Project;
use App\Models\Skill;
use App\Models\Task;
use App\Models\User;
use App\Services\Notifier;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

class SaveTask
{
    /**
     * @param  array<string, mixed>  $input
     */
    public function handle(User $actor, Project $project, ?Task $task, array $input): Task
    {
        $data = Validator::make($input, [
            'title' => ['required', 'string', 'max:200'],
            'description' => ['nullable', 'string', 'max:10000'],
            'priority' => ['required', Rule::enum(TaskPriority::class)],
            'due_on' => ['nullable', 'date'],
            'milestone_id' => ['nullable', 'integer', Rule::exists('milestones', 'id')->where('project_id', $project->id)],
            'assignee_ids' => ['array'],
            'assignee_ids.*' => ['integer', 'distinct', Rule::exists('project_members', 'user_id')
                ->where('project_id', $project->id)->where('role', ProjectRole::Member->value)],
            'skill_ids' => ['array'],
            'skill_ids.*' => ['integer', Rule::exists(Skill::class, 'id')->whereNull('archived_at')],
        ], [
            'assignee_ids.*.exists' => __('Tasks can only be assigned to mentees who are members of the project.'),
        ])->validate();

        return DB::transaction(function () use ($actor, $project, $task, $data) {
            $task ??= new Task([
                'project_id' => $project->id,
                'status' => WorkStatus::Assigned,
                'created_by' => $actor->id,
                'position' => (int) $project->tasks()->where('status', WorkStatus::Assigned)->max('position') + 1,
            ]);

            $task->fill([
                'title' => $data['title'],
                'description' => $data['description'] ?: null,
                'priority' => $data['priority'],
                'due_on' => $data['due_on'] ?: null,
                'milestone_id' => $data['milestone_id'] ?? null,
            ])->save();

            $changes = $task->assignees()->sync(
                collect($data['assignee_ids'] ?? [])->mapWithKeys(fn ($id) => [$id => ['assigned_by' => $actor->id]])->all(),
            );

            if ($changes['attached'] !== []) {
                app(Notifier::class)->taskAssigned($task->setRelation('project', $project), User::whereIn('id', $changes['attached'])->get(), $actor);
            }

            if ($changes['detached'] !== []) {
                app(Notifier::class)->taskUnassigned($task->setRelation('project', $project), User::whereIn('id', $changes['detached'])->get(), $actor);
            }
            $task->skills()->sync($data['skill_ids'] ?? []);

            return $task;
        });
    }
}
