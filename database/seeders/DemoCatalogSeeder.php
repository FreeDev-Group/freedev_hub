<?php

namespace Database\Seeders;

use App\Enums\CompetencyLevel;
use App\Enums\TrainingType;
use App\Enums\WorkStatus;
use App\Models\LearningPath;
use App\Models\Skill;
use App\Models\SkillAssessment;
use App\Models\SkillCategory;
use App\Models\Training;
use App\Models\TrainingAssignment;
use App\Models\User;
use Illuminate\Database\Seeder;

/**
 * Local demo skills, training catalog and Kevin's competencies/training.
 */
class DemoCatalogSeeder extends Seeder
{
    public function run(): void
    {
        $framework = [
            'Backend' => ['PHP', 'Laravel', 'REST API design', 'Queues and jobs'],
            'Frontend' => ['HTML and accessibility', 'Tailwind CSS', 'Livewire', 'JavaScript'],
            'Quality' => ['Automated testing', 'Code review', 'Debugging'],
            'Databases' => ['SQL', 'Data modelling'],
            'Soft skills' => ['Communication', 'Time management', 'Teamwork'],
        ];

        $skills = [];
        foreach (array_keys($framework) as $position => $categoryName) {
            $category = SkillCategory::create(['name' => $categoryName, 'position' => $position + 1]);
            foreach ($framework[$categoryName] as $name) {
                $skills[$name] = Skill::create(['skill_category_id' => $category->id, 'name' => $name]);
            }
        }

        $admin = User::where('email', 'admin@freedev.test')->first();
        $julien = User::where('email', 'mentor@freedev.test')->first();
        $kevin = User::where('email', 'mentee@freedev.test')->first();

        $catalog = [
            ['Laravel Bootcamp', TrainingType::External, 'https://bootcamp.laravel.com', 8, ['PHP', 'Laravel']],
            ['Eloquent relationships workshop', TrainingType::Internal, null, 3, ['Laravel', 'Data modelling']],
            ['Testing Laravel applications', TrainingType::External, 'https://laravel.com/docs/testing', 6, ['Automated testing', 'Laravel']],
            ['Livewire fundamentals', TrainingType::External, 'https://livewire.laravel.com/docs', 5, ['Livewire']],
            ['Accessible forms clinic', TrainingType::Internal, null, 2, ['HTML and accessibility']],
            ['Giving and receiving code review', TrainingType::Internal, null, 2, ['Code review', 'Communication']],
            ['SQL for application developers', TrainingType::External, 'https://www.sqlite.org/lang.html', 4, ['SQL']],
        ];

        $trainings = [];
        foreach ($catalog as [$title, $type, $url, $hours, $skillNames]) {
            $training = Training::create([
                'title' => $title, 'type' => $type, 'resource_url' => $url,
                'estimated_hours' => $hours, 'created_by' => $admin->id,
            ]);
            $training->skills()->sync(collect($skillNames)->map(fn ($n) => $skills[$n]->id));
            $trainings[$title] = $training;
        }

        $path = LearningPath::create(['name' => 'Laravel fundamentals', 'description' => 'From first route to tested features.', 'created_by' => $admin->id]);
        $path->trainings()->sync([
            $trainings['Laravel Bootcamp']->id => ['position' => 1],
            $trainings['Eloquent relationships workshop']->id => ['position' => 2],
            $trainings['Testing Laravel applications']->id => ['position' => 3],
        ]);

        foreach ([['Laravel Bootcamp', WorkStatus::InProgress, -2], ['Eloquent relationships workshop', WorkStatus::Assigned, 7], ['Testing Laravel applications', WorkStatus::Assigned, 21]] as [$title, $status, $days]) {
            TrainingAssignment::create([
                'training_id' => $trainings[$title]->id, 'mentee_id' => $kevin->id, 'assigned_by' => $julien->id,
                'learning_path_id' => $path->id, 'status' => $status, 'due_on' => now()->addDays($days),
                'started_at' => $status === WorkStatus::InProgress ? now()->subWeek() : null,
            ]);
        }

        $history = [
            ['PHP', CompetencyLevel::Beginner, 6, 'Writes basic scripts with guidance.'],
            ['PHP', CompetencyLevel::Assisted, 1, 'Comfortable with OOP; needs help with interfaces.'],
            ['Laravel', CompetencyLevel::Assisted, 1, 'Builds CRUD features with occasional support.'],
            ['Automated testing', CompetencyLevel::Beginner, 1, 'Started writing feature tests.'],
            ['Communication', CompetencyLevel::Autonomous, 2, 'Clear weekly reports and stand-up updates.'],
        ];
        foreach ($history as [$name, $level, $weeksAgo, $comment]) {
            SkillAssessment::create([
                'mentee_id' => $kevin->id, 'skill_id' => $skills[$name]->id, 'assessor_id' => $julien->id,
                'level' => $level, 'comment' => $comment, 'assessed_at' => now()->subWeeks($weeksAgo),
            ]);
        }
    }
}
