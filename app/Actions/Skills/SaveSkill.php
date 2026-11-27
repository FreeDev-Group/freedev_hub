<?php

namespace App\Actions\Skills;

use App\Models\Skill;
use App\Models\SkillCategory;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

class SaveSkill
{
    /**
     * @param  array<string, mixed>  $input
     */
    public function handle(?Skill $skill, array $input): Skill
    {
        $data = Validator::make($input, [
            'skill_category_id' => ['required', 'integer', Rule::exists(SkillCategory::class, 'id')],
            'name' => [
                'required', 'string', 'max:120',
                Rule::unique(Skill::class)->where('skill_category_id', $input['skill_category_id'] ?? null)->ignore($skill?->id),
            ],
            'description' => ['nullable', 'string', 'max:1000'],
        ])->validate();

        $skill ??= new Skill;
        $skill->fill([
            'skill_category_id' => $data['skill_category_id'],
            'name' => $data['name'],
            'description' => $data['description'] ?: null,
        ])->save();

        return $skill;
    }
}
