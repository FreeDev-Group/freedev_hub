<?php

namespace App\Actions\Training;

use App\Enums\TrainingType;
use App\Models\Skill;
use App\Models\Training;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

class SaveTraining
{
    /**
     * @param  array<string, mixed>  $input
     */
    public function handle(User $author, ?Training $training, array $input): Training
    {
        $data = Validator::make($input, [
            'title' => ['required', 'string', 'max:160'],
            'description' => ['nullable', 'string', 'max:5000'],
            'type' => ['required', Rule::enum(TrainingType::class)],
            'resource_url' => ['nullable', 'required_if:type,external', 'url:http,https', 'max:2048'],
            'estimated_hours' => ['nullable', 'integer', 'min:1', 'max:1000'],
            'skill_ids' => ['array'],
            'skill_ids.*' => ['integer', Rule::exists(Skill::class, 'id')->whereNull('archived_at')],
        ])->validate();

        return DB::transaction(function () use ($author, $training, $data) {
            $training ??= new Training(['created_by' => $author->id]);
            $training->fill([
                'title' => $data['title'],
                'description' => $data['description'] ?: null,
                'type' => $data['type'],
                'resource_url' => $data['resource_url'] ?: null,
                'estimated_hours' => $data['estimated_hours'] ?: null,
            ])->save();

            $training->skills()->sync($data['skill_ids'] ?? []);

            return $training;
        });
    }
}
