<?php

namespace App\Actions\System;

use App\Models\ResourceCategory;
use App\Models\User;
use App\Services\System\AuditLogger;
use App\Support\Icons;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class SaveResourceCategory
{
    public function __construct(protected AuditLogger $audit) {}

    /**
     * @param  array{name?: string, icon?: string, description?: ?string, position?: mixed}  $input
     */
    public function handle(User $actor, ?ResourceCategory $category, array $input): ResourceCategory
    {
        $data = Validator::make($input, [
            'name' => ['required', 'string', 'max:120', Rule::unique('resource_categories', 'name')->ignore($category?->id)],
            'icon' => ['required', 'string', 'max:60', 'regex:/^[a-z0-9-]+$/', fn ($attribute, $value, $fail) => Icons::exists((string) $value) || $fail(__('Unknown icon name.'))],
            'description' => ['nullable', 'string', 'max:500'],
            'position' => ['nullable', 'integer', 'between:0,999'],
        ])->validate();

        $category ??= new ResourceCategory;
        $category->fill(['name' => $data['name'], 'icon' => $data['icon'], 'description' => ($data['description'] ?? '') ?: null, 'position' => (int) ($data['position'] ?? 0)])->save();
        $this->audit->record('resources.category_saved', $category, ['name' => $category->name], $actor);

        return $category;
    }

    public function delete(User $actor, ResourceCategory $category): void
    {
        if ($category->resources()->exists()) {
            throw ValidationException::withMessages(['category' => __('Move or archive this category’s resources first. Categories with resources cannot be deleted.')]);
        }

        $this->audit->record('resources.category_deleted', null, ['name' => $category->name], $actor);
        $category->delete();
    }
}
