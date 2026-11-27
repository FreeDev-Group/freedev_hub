<?php

namespace App\Actions\Skills;

use App\Models\SkillCategory;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

class SaveSkillCategory
{
    /**
     * @param  array<string, mixed>  $input
     */
    public function handle(?SkillCategory $category, array $input): SkillCategory
    {
        $data = Validator::make($input, [
            'name' => ['required', 'string', 'max:120', Rule::unique(SkillCategory::class)->ignore($category?->id)],
            'description' => ['nullable', 'string', 'max:1000'],
        ])->validate();

        $category ??= new SkillCategory(['position' => (int) SkillCategory::max('position') + 1]);
        $category->fill(['name' => $data['name'], 'description' => $data['description'] ?: null])->save();

        return $category;
    }
}
