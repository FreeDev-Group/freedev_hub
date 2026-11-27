<?php

namespace Database\Seeders;

use App\Actions\Evaluations\SaveProjectEvaluation;
use App\Actions\Evaluations\StartProjectEvaluation;
use App\Enums\ProjectRole;
use App\Enums\ProjectStatus;
use App\Enums\TaskPriority;
use App\Enums\WorkStatus;
use App\Models\EvaluationTemplate;
use App\Models\Project;
use App\Models\User;
use Illuminate\Database\Seeder;

/**
 * A completed project with one published and one draft evaluation.
 */
class DemoEvaluationSeeder extends Seeder
{
    public function run(): void
    {
        $julien = User::where('email', 'mentor@freedev.test')->first();
        $kevin = User::where('email', 'mentee@freedev.test')->first();
        $teammate = $julien->mentorMentorships()->active()->where('mentee_id', '!=', $kevin->id)->with('mentee')->first()?->mentee;
        $template = EvaluationTemplate::where('is_default', true)->first();

        $project = Project::create([
            'name' => 'Portfolio generator',
            'description' => 'CLI tool generating static portfolio sites from a YAML file.',
            'status' => ProjectStatus::Completed, 'starts_on' => now()->subWeeks(10), 'due_on' => now()->subWeeks(2),
            'created_by' => $julien->id,
        ]);
        $project->memberships()->create(['user_id' => $julien->id, 'role' => ProjectRole::Lead, 'added_by' => $julien->id]);

        foreach (array_filter([$kevin, $teammate]) as $i => $mentee) {
            $project->memberships()->create(['user_id' => $mentee->id, 'role' => ProjectRole::Member, 'added_by' => $julien->id]);
            $task = $project->tasks()->create([
                'title' => $i === 0 ? 'YAML parser and validation' : 'HTML theme rendering',
                'status' => WorkStatus::Validated, 'priority' => TaskPriority::Medium, 'position' => $i + 1,
                'created_by' => $julien->id, 'validated_at' => now()->subWeeks(3), 'validated_by' => $julien->id,
            ]);
            $task->assignees()->sync([$mentee->id => ['assigned_by' => $julien->id]]);
        }

        $evaluation = app(StartProjectEvaluation::class)->handle($julien, $project, $kevin, $template);
        $scores = [8, 7, 8, 6, 7, 8, 9, 8, 5];
        app(SaveProjectEvaluation::class)->handle($julien, $evaluation, [
            'scores' => $evaluation->scores->values()->mapWithKeys(fn ($s, $i) => [$s->id => ['score' => $scores[$i] ?? 7, 'comment' => '']])->all(),
            'strengths' => 'Solid parsing logic with clear error messages; helpful teammate during pairing sessions.',
            'weaknesses' => 'Asked for help late when blocked; README was minimal.',
            'recommendations' => 'Raise blockers within a day and document setup steps as you go.',
        ], publish: true);

        if ($teammate) {
            app(StartProjectEvaluation::class)->handle($julien, $project, $teammate, $template);
        }
    }
}
