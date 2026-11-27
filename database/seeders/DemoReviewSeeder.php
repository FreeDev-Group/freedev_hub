<?php

namespace Database\Seeders;

use App\Actions\Reviews\ReviewSubmission;
use App\Actions\Reviews\SubmitWork;
use App\Enums\ReviewDecision;
use App\Enums\WorkStatus;
use App\Models\Task;
use App\Models\TrainingAssignment;
use App\Models\User;
use Illuminate\Database\Seeder;

/**
 * Demo submissions created through the real workflow actions.
 */
class DemoReviewSeeder extends Seeder
{
    public function run(): void
    {
        $julien = User::where('email', 'mentor@freedev.test')->first();
        $kevin = User::where('email', 'mentee@freedev.test')->first();
        $submit = app(SubmitWork::class);
        $review = app(ReviewSubmission::class);

        // Training awaiting review.
        $bootcamp = TrainingAssignment::where('mentee_id', $kevin->id)->whereHas('training', fn ($q) => $q->where('title', 'Laravel Bootcamp'))->first();
        $submit->handle($kevin, $bootcamp, 'Completed all chapters, including the Inertia section.', ['https://bootcamp.laravel.com/certificate/demo']);

        // Task validated after one round of changes.
        $model = Task::where('title', 'Design the events data model')->first();
        $author = $model->assignees->first();
        $first = $submit->handle($author, $model, 'First draft of the schema.', ['https://github.com/freedev/community-website/pull/3']);
        $review->handle($julien, $first, ReviewDecision::ChangesRequested, 'Add indexes on event dates and a unique constraint on slugs.');
        $model->refresh()->forceFill(['status' => WorkStatus::InProgress])->save();
        $second = $submit->handle($author, $model->refresh(), 'Indexes and unique slug added.', ['https://github.com/freedev/community-website/pull/5']);
        $review->handle($julien, $second, ReviewDecision::Approved, 'Clean migration, well done.');
    }
}
