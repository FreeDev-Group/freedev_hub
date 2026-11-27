<?php

namespace App\Actions\Users;

use App\Enums\Locale;
use App\Enums\Role;
use App\Models\Cohort;
use App\Models\User;
use Illuminate\Validation\Rule;

trait UserRules
{
    /**
     * @return array<string, mixed>
     */
    protected function rules(?User $user = null): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'lowercase', 'email', 'max:255', Rule::unique(User::class)->ignore($user?->id)],
            'role' => ['required', Rule::enum(Role::class)->only(Role::assignable())],
            'cohort_id' => ['nullable', 'integer', Rule::exists(Cohort::class, 'id')],
            'locale' => ['required', Rule::enum(Locale::class)],
        ];
    }
}
