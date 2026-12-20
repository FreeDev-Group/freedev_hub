<?php

namespace App\Actions\Settings;

use App\Enums\Locale;
use App\Models\User;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class UpdateProfile
{
    /**
     * @param  array<string, mixed>  $input
     *
     * @throws ValidationException
     */
    public function handle(User $user, array $input): User
    {
        $validated = Validator::make($input, [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'lowercase', 'email', 'max:255', Rule::unique(User::class)->ignore($user->id)],
            'locale' => ['required', Rule::enum(Locale::class)],
            // Used to show and enter meeting times; empty means the platform time zone.
            'timezone' => ['sometimes', 'nullable', 'timezone:all'],
        ])->validate();

        if (array_key_exists('timezone', $validated)) {
            $validated['timezone'] = $validated['timezone'] ?: null;
        }

        $user->fill($validated);

        if ($user->isDirty('email')) {
            $user->email_verified_at = null;
        }

        $user->save();

        return $user;
    }
}
