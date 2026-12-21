<?php

namespace App\Enums;

/**
 * Groups notification types in the notification center and preferences.
 */
enum NotificationCategory: string
{
    case Account = 'account';
    case Projects = 'projects';
    case Training = 'training';
    case Reviews = 'reviews';
    case Mentoring = 'mentoring';
    case Messages = 'messages';
    case Deadlines = 'deadlines';

    public function label(): string
    {
        return match ($this) {
            self::Account => __('Account and mentorship'),
            self::Projects => __('Projects and tasks'),
            self::Training => __('Training and learning'),
            self::Reviews => __('Reviews and evaluations'),
            self::Mentoring => __('Mentoring and follow-up'),
            self::Messages => __('Messages and announcements'),
            self::Deadlines => __('Deadlines and reminders'),
        };
    }

    /**
     * @return list<NotificationType>
     */
    public function types(): array
    {
        return array_values(array_filter(NotificationType::cases(), fn (NotificationType $t) => $t->category() === $this));
    }
}
