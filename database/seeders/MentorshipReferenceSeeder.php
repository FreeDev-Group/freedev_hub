<?php

namespace Database\Seeders;

use App\Enums\OnboardingCheck;
use App\Enums\OnboardingStepMode;
use App\Models\AssessmentCriterion;
use App\Models\OnboardingStep;
use Illuminate\Database\Seeder;

/**
 * Default onboarding checklist and initial assessment criteria (Phase 11). Idempotent: steps are
 * matched by key and criteria by name; existing rows (and administrators' edits) are kept.
 */
class MentorshipReferenceSeeder extends Seeder
{
    public const STEPS = [
        ['account_activation', 'Account activation', 'Accept the invitation and choose a password.', OnboardingStepMode::Automatic, OnboardingCheck::AccountActivated],
        ['profile_completion', 'Profile completion', 'Check your name and language and set your time zone in Settings → Profile.', OnboardingStepMode::Automatic, OnboardingCheck::ProfileCompleted],
        ['github_connection', 'GitHub account connection', 'Connect your GitHub account in Settings → GitHub (only when your learning path uses GitHub).', OnboardingStepMode::Automatic, OnboardingCheck::GitHubConnected],
        ['initial_assessment', 'Initial competency assessment', 'Your mentor records your starting level and recommendations.', OnboardingStepMode::Automatic, OnboardingCheck::InitialAssessment],
        ['freedev_resources', 'Introduction to FreeDev resources', 'Explore the Resource Center, the training catalog and FreeDev services, then confirm.', OnboardingStepMode::Mentee, null],
        ['development_goals', 'Personal development goals', 'Agree on your first development goals with your mentor.', OnboardingStepMode::Automatic, OnboardingCheck::DevelopmentGoals],
        ['learning_path', 'Initial learning path', 'Your mentor assigns your first training or learning path.', OnboardingStepMode::Automatic, OnboardingCheck::LearningPath],
    ];

    public const CRITERIA = [
        ['Technical knowledge', 'Knowledge of the technologies used in the mentee’s track.'],
        ['Programming fundamentals', 'Algorithms, data structures, version control and code organization.'],
        ['Problem-solving', 'Analysing a problem, breaking it down and finding a solution.'],
        ['Communication', 'Explaining work, asking for help and writing clearly.'],
        ['Teamwork', 'Collaborating, reviewing and sharing knowledge.'],
        ['Autonomy', 'Progressing without constant guidance and taking initiative.'],
        ['Professional discipline', 'Punctuality, commitment, respecting deadlines and processes.'],
    ];

    public function run(): void
    {
        foreach (self::STEPS as $i => [$key, $title, $description, $mode, $check]) {
            OnboardingStep::firstOrCreate(['key' => $key], [
                'title' => $title, 'description' => $description, 'mode' => $mode, 'check_key' => $check,
                'is_required' => true, 'position' => $i + 1,
            ]);
        }

        foreach (self::CRITERIA as $i => [$name, $description]) {
            AssessmentCriterion::firstOrCreate(['name' => $name], ['description' => $description, 'position' => $i + 1]);
        }
    }
}
