<?php

namespace App\Enums;

/**
 * Existing records a development plan or a cohort objective refers to (never copied).
 * Completion always comes from validated work or explicit mentor assessments.
 */
enum PlanItemType: string
{
    case Goal = 'goal';
    case Skill = 'skill';
    case Training = 'training';
    case LearningPath = 'learning_path';
    case Task = 'task';
    case Project = 'project';

    public function label(): string
    {
        return match ($this) {
            self::Goal => __('Development goal'),
            self::Skill => __('Target competency'),
            self::Training => __('Training'),
            self::LearningPath => __('Learning path'),
            self::Task => __('Practical task'),
            self::Project => __('Practical project'),
        };
    }

    public function icon(): string
    {
        return match ($this) {
            self::Goal => 'flag',
            self::Skill => 'chart-bar',
            self::Training => 'academic-cap',
            self::LearningPath => 'map',
            self::Task => 'check-circle',
            self::Project => 'folder',
        };
    }

    /** How the item is completed, shown next to its progress. */
    public function rule(): string
    {
        return match ($this) {
            self::Goal => __('Achieved goal'),
            self::Skill => __('Mentor assessment at or above the target level'),
            self::Training => __('Validated training'),
            self::LearningPath => __('Every training of the path validated'),
            self::Task => __('Validated task'),
            self::Project => __('Published project evaluation'),
        };
    }

    /** Types a cohort objective can target (goals and tasks are individual). */
    public static function forCohorts(): array
    {
        return [self::Skill, self::Training, self::LearningPath, self::Project];
    }
}
