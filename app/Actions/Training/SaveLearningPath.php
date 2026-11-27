<?php

namespace App\Actions\Training;

use App\Models\LearningPath;
use App\Models\Training;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

class SaveLearningPath
{
    /**
     * @param  array<string, mixed>  $input  training_ids in path order
     */
    public function handle(User $author, ?LearningPath $path, array $input): LearningPath
    {
        $data = Validator::make($input, [
            'name' => ['required', 'string', 'max:120', Rule::unique(LearningPath::class)->ignore($path?->id)],
            'description' => ['nullable', 'string', 'max:2000'],
            'training_ids' => ['required', 'array', 'min:1'],
            'training_ids.*' => ['integer', 'distinct', Rule::exists(Training::class, 'id')->whereNull('archived_at')],
        ], attributes: ['training_ids' => __('training')])->validate();

        return DB::transaction(function () use ($author, $path, $data) {
            $path ??= new LearningPath(['created_by' => $author->id]);
            $path->fill(['name' => $data['name'], 'description' => $data['description'] ?: null])->save();

            $path->trainings()->sync(
                collect($data['training_ids'])->values()->mapWithKeys(fn ($id, $i) => [$id => ['position' => $i + 1]])->all(),
            );

            return $path;
        });
    }
}
