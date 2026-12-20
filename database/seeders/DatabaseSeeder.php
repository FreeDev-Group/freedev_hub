<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call([RolesAndPermissionsSeeder::class, EvaluationTemplateSeeder::class, ResourceCategorySeeder::class, MentorshipReferenceSeeder::class]);

        if (app()->environment('local', 'testing')) {
            $this->call([DemoUserSeeder::class, DemoCatalogSeeder::class, DemoProjectSeeder::class, DemoReviewSeeder::class, DemoEvaluationSeeder::class, DemoSystemSeeder::class]);
        }
    }
}
