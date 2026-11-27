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

    public function label(): string
    {
        return match ($this) {
            self::ResourceCenter => __('Resource Center'),
            self::WeeklyReports => __('Weekly reports'),
            self::LearningPaths => __('Learning paths'),
        };
    }

    public function description(): string
    {
        return match ($this) {
            self::ResourceCenter => __('Shared library of tools, documentation and opportunities.'),
            self::WeeklyReports => __('Weekly progress reports written by mentees and reviewed by mentors.'),
            self::LearningPaths => __('Ordered sequences of training assigned as a whole.'),
        };
    }
}
