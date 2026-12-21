<?php

namespace App\Enums;

/**
 * Purpose of a project or cohort channel. Announcement channels are read-only for members:
 * only channel managers (project leads, cohort mentors, administrators) post there.
 */
enum ChannelKind: string
{
    case General = 'general';
    case Technical = 'technical';
    case Questions = 'questions';
    case Announcements = 'announcements';
    case Knowledge = 'knowledge';
    case Training = 'training';
    case Custom = 'custom';

    public function label(): string
    {
        return match ($this) {
            self::General => __('General'),
            self::Technical => __('Technical discussion'),
            self::Questions => __('Questions and answers'),
            self::Announcements => __('Announcements'),
            self::Knowledge => __('Knowledge sharing'),
            self::Training => __('Training discussion'),
            self::Custom => __('Custom'),
        };
    }

    public function icon(): string
    {
        return match ($this) {
            self::General => 'hashtag',
            self::Technical => 'code-bracket',
            self::Questions => 'question-mark-circle',
            self::Announcements => 'megaphone',
            self::Knowledge => 'light-bulb',
            self::Training => 'academic-cap',
            self::Custom => 'chat-bubble-left-right',
        };
    }

    /** Only managers post in announcement channels. */
    public function managersOnly(): bool
    {
        return $this === self::Announcements;
    }

    /**
     * Channels created automatically for each project or cohort, in display order.
     *
     * @return list<self>
     */
    public static function defaultsFor(ConversationType $type): array
    {
        return match ($type) {
            ConversationType::Project => [self::General, self::Technical, self::Questions, self::Announcements],
            ConversationType::Cohort => [self::General, self::Announcements, self::Questions, self::Knowledge, self::Training],
            default => [],
        };
    }

    /**
     * Kinds a manager may choose for an additional channel.
     *
     * @return list<self>
     */
    public static function creatable(): array
    {
        return [self::Custom, self::Technical, self::Questions, self::Announcements, self::Knowledge, self::Training];
    }
}
