<?php

namespace App\Enums;

/**
 * Onboarding steps the platform verifies from existing records (no self-declaration).
 */
enum OnboardingCheck: string
{
    case AccountActivated = 'account_activated';
    case ProfileCompleted = 'profile_completed';
    case GitHubConnected = 'github_connected';
    case InitialAssessment = 'initial_assessment';
    case DevelopmentGoals = 'development_goals';
    case LearningPath = 'learning_path';

    public function label(): string
    {
        return match ($this) {
            self::AccountActivated => __('Account activated'),
            self::ProfileCompleted => __('Profile completed (name, language and time zone)'),
            self::GitHubConnected => __('GitHub account connected'),
            self::InitialAssessment => __('Initial assessment published by the mentor'),
            self::DevelopmentGoals => __('At least one development goal defined'),
            self::LearningPath => __('Initial training or learning path assigned'),
        };
    }
}
