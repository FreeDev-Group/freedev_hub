<?php

namespace App\Actions\Skills;

use App\Models\SkillCategory;
use Illuminate\Validation\ValidationException;

class DeleteSkillCategory
{
    public function handle(SkillCategory $category): void
    {
        if ($category->skills()->exists()) {
            throw ValidationException::withMessages(['catalog' => __('Only categories without skills can be deleted.')]);
        }

        $category->delete();
    }
}
