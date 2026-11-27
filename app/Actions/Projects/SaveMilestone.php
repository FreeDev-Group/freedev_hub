<?php

namespace App\Actions\Projects;

use App\Models\Milestone;
use App\Models\Project;
use Illuminate\Support\Facades\Validator;

class SaveMilestone
{
    /**
     * @param  array<string, mixed>  $input
     */
    public function handle(Project $project, ?Milestone $milestone, array $input): Milestone
    {
        $data = Validator::make($input, [
            'title' => ['required', 'string', 'max:160'],
            'description' => ['nullable', 'string', 'max:2000'],
            'due_on' => ['nullable', 'date'],
        ])->validate();

        $milestone ??= new Milestone(['project_id' => $project->id]);
        $milestone->fill([
            'title' => $data['title'],
            'description' => $data['description'] ?: null,
            'due_on' => $data['due_on'] ?: null,
        ])->save();

        return $milestone;
    }
}
