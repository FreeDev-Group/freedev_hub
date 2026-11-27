<?php

namespace App\Actions\Mentorship;

use App\Enums\GoalStatus;
use App\Models\DevelopmentGoal;
use App\Models\User;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

class SaveDevelopmentGoal
{
    /**
     * @param  array<string, mixed>  $input
     */
    public function handle(User $author, User $mentee, ?DevelopmentGoal $goal, array $input): DevelopmentGoal
    {
        $data = Validator::make($input, [
            'title' => ['required', 'string', 'max:160'],
            'description' => ['nullable', 'string', 'max:2000'],
            'due_on' => ['nullable', 'date'],
            'status' => ['required', Rule::enum(GoalStatus::class)],
        ])->validate();

        $status = GoalStatus::from($data['status']);

        $goal ??= new DevelopmentGoal(['mentee_id' => $mentee->id, 'created_by' => $author->id]);

        $goal->fill([
            'title' => $data['title'],
            'description' => $data['description'] ?: null,
            'due_on' => $data['due_on'] ?: null,
            'status' => $status,
            'achieved_at' => $status === GoalStatus::Achieved ? ($goal->achieved_at ?? now()) : null,
        ])->save();

        return $goal;
    }
}
