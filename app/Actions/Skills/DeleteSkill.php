<?php

namespace App\Actions\Skills;

use App\Models\Skill;
use Illuminate\Validation\ValidationException;

class DeleteSkill
{
    public function handle(Skill $skill): void
    {
        if ($skill->assessments()->exists() || $skill->trainings()->exists()) {
            throw ValidationException::withMessages(['catalog' => __('This skill is used by assessments or training. Archive it instead.')]);
        }

        $skill->delete();
    }
}
