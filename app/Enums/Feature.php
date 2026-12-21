<?php

namespace App\Enums;

/**
 * Optional modules. Disabling a module hides and blocks it; its data is kept.
 * Mandatory workflows (projects, reviews, evaluations) are not optional.
 */
enum Feature: string
{
    case ResourceCenter = 'resource_center';
    case WeeklyReports = 'weekly_reports';
    case LearningPaths = 'learning_paths';
    case AiAssistant = 'ai_assistant';
    case Communication = 'communication';

    public function label(): string
    {
        return match ($this) {
            self::ResourceCenter => __('Resource Center'),
            self::WeeklyReports => __('Weekly reports'),
            self::LearningPaths => __('Learning paths'),
            self::AiAssistant => __('FreeDev AI'),
            self::Communication => __('Messages and channels'),
        };
    }

    public function description(): string
    {
        return match ($this) {
            self::ResourceCenter => __('Shared library of tools, documentation and opportunities.'),
            self::WeeklyReports => __('Weekly progress reports written by mentees and reviewed by mentors.'),
            self::LearningPaths => __('Ordered sequences of training assigned as a whole.'),
            self::AiAssistant => __('AI tutor for administrators, mentors and mentees, served by the local language model.'),
            self::Communication => __('Private messages, project and cohort channels, and announcements.'),
        };
    }

    /**
     * State used until a super administrator sets a flag. The AI assistant stays
     * off until it is configured (AI_ENABLED); other modules are on.
     */
    public function enabledByDefault(): bool
    {
        return match ($this) {
            self::AiAssistant => (bool) config('ai.enabled'),
            default => true,
        };
    }
}
