<?php

namespace App\Actions\Settings;

use App\Enums\NotificationType;
use App\Models\User;

class UpdateNotificationPreferences
{
    /**
     * @param  array<string, array{database?: mixed, mail?: mixed}>  $input
     */
    public function handle(User $user, array $input): void
    {
        $preferences = [];

        foreach (NotificationType::cases() as $type) {
            $preferences[$type->value] = [
                'database' => (bool) ($input[$type->value]['database'] ?? $user->wantsNotification($type, 'database')),
                'mail' => (bool) ($input[$type->value]['mail'] ?? $user->wantsNotification($type, 'mail')),
            ];
        }

        $user->forceFill(['notification_preferences' => $preferences])->save();
    }
}
