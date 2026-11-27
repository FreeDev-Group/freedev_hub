<?php

namespace Database\Seeders;

use App\Models\EvaluationTemplate;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Creates the programme's default evaluation template. Idempotent: safe on every deployment.
 */
class EvaluationTemplateSeeder extends Seeder
{
    public function run(): void
    {
        if (EvaluationTemplate::exists()) {
            return;
        }

        DB::transaction(function () {
            $template = EvaluationTemplate::create([
                'name' => 'Standard project evaluation',
                'description' => 'Default FreeDev criteria for end-of-project mentee evaluations.',
                'is_default' => true,
            ]);

            $position = 0;
            foreach (EvaluationTemplate::DEFAULT_CRITERIA as $name => $weight) {
                $template->criteria()->create(['name' => $name, 'weight' => $weight, 'position' => ++$position]);
            }
        });
    }
}
