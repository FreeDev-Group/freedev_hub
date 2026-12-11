<?php

namespace App\Actions\Settings;

use App\Enums\NotificationType;
use App\Models\User;

class UpdateNotificationPreferences
{
    /**
     * Stores the submitted choices for known types only. Saved choices for other types are kept,
     * and types never submitted keep following the defaults (in-app on, e-mail off), so new
     * notification types get sensible defaults without a data migration.
     *
     * @param  array<string, array{database?: mixed, mail?: mixed}>  $input
     */
    public function handle(User $user, array $input): void
    {
        $preferences = array_intersect_key(
            (array) $user->notification_preferences,
            array_flip(array_map(fn (NotificationType $t) => $t->value, NotificationType::cases())),
        );

        foreach (NotificationType::cases() as $type) {
            if (! is_array($input[$type->value] ?? null)) {
                continue;
            }

            $preferences[$type->value] = [
                'database' => (bool) ($input[$type->value]['database'] ?? $user->wantsNotification($type, 'database')),
                'mail' => (bool) ($input[$type->value]['mail'] ?? $user->wantsNotification($type, 'mail')),
            ];
        }

        $user->forceFill(['notification_preferences' => $preferences])->save();
    }
}
