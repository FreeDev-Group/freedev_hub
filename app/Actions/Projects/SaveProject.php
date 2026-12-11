<?php

namespace App\Actions\Projects;

use App\Enums\ProjectRole;
use App\Enums\ProjectStatus;
use App\Models\Project;
use App\Models\User;
use App\Services\Notifier;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class SaveProject
{
    /**
     * @param  array<string, mixed>  $input
     */
    public function handle(User $actor, ?Project $project, array $input): Project
    {
        $data = Validator::make($input, [
            'name' => ['required', 'string', 'max:160'],
            'description' => ['nullable', 'string', 'max:5000'],
            'status' => ['required', Rule::enum(ProjectStatus::class)],
            'starts_on' => ['nullable', 'date'],
            'due_on' => ['nullable', 'date', 'after_or_equal:starts_on'],
        ])->validate();

        $data = array_map(fn ($v) => $v === '' ? null : $v, $data);

        if ($project?->isClosed() && $data['status'] !== ProjectStatus::Completed->value) {
            throw ValidationException::withMessages(['status' => __('A closed project stays completed.')]);
        }

        return DB::transaction(function () use ($actor, $project, $data) {
            $creating = $project === null;
            $project ??= new Project(['created_by' => $actor->id]);
            $project->fill($data)->save();

            if ($creating) {
                $project->memberships()->create([
                    'user_id' => $actor->id,
                    'role' => ProjectRole::Lead,
                    'added_by' => $actor->id,
                ]);

                app(Notifier::class)->projectCreated($project, $actor);
            }

            return $project;
        });
    }
}
