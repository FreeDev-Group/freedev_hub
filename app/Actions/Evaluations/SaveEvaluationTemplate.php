<?php

namespace App\Actions\Evaluations;

use App\Models\EvaluationTemplate;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Creates or updates a template and replaces its criteria.
 *
 * Existing evaluations keep their own snapshot of criteria and weights.
 */
class SaveEvaluationTemplate
{
    /**
     * @param  array{name?: string, description?: ?string, is_default?: bool, criteria?: array<int, array{name?: string, description?: ?string, weight?: int|string}>}  $input
     */
    public function handle(User $actor, ?EvaluationTemplate $template, array $input): EvaluationTemplate
    {
        $data = Validator::make($input, [
            'name' => ['required', 'string', 'max:120', Rule::unique('evaluation_templates', 'name')->ignore($template?->id)],
            'description' => ['nullable', 'string', 'max:2000'],
            'is_default' => ['boolean'],
            'criteria' => ['required', 'array', 'min:1', 'max:20'],
            'criteria.*.name' => ['required', 'string', 'max:120', 'distinct:ignore_case'],
            'criteria.*.description' => ['nullable', 'string', 'max:1000'],
            'criteria.*.weight' => ['required', 'integer', 'between:1,100'],
        ], [
            'criteria.required' => __('Add at least one criterion.'),
            'criteria.*.name.distinct' => __('Criterion names must be unique.'),
        ], [
            'criteria.*.name' => __('criterion name'),
            'criteria.*.weight' => __('weight'),
        ])->validate();

        $total = array_sum(array_map(fn ($c) => (int) $c['weight'], $data['criteria']));

        if ($total !== 100) {
            throw ValidationException::withMessages(['criteria' => __('Weights must total 100% (currently :total%).', ['total' => $total])]);
        }

        $isDefault = (bool) ($data['is_default'] ?? false);

        if ($isDefault && $template?->isArchived()) {
            throw ValidationException::withMessages(['is_default' => __('Restore the template before making it the default.')]);
        }

        if (! $isDefault && $template?->is_default) {
            throw ValidationException::withMessages(['is_default' => __('Choose another default template first.')]);
        }

        return DB::transaction(function () use ($actor, $template, $data, $isDefault) {
            $template ??= new EvaluationTemplate(['created_by' => $actor->id]);
            $template->fill([
                'name' => $data['name'],
                'description' => ($data['description'] ?? '') ?: null,
                'is_default' => $isDefault,
            ])->save();

            if ($isDefault) {
                EvaluationTemplate::whereKeyNot($template->id)->where('is_default', true)->update(['is_default' => false]);
            }

            $template->criteria()->delete();
            foreach (array_values($data['criteria']) as $i => $criterion) {
                $template->criteria()->create([
                    'name' => $criterion['name'],
                    'description' => ($criterion['description'] ?? '') ?: null,
                    'weight' => (int) $criterion['weight'],
                    'position' => $i + 1,
                ]);
            }

            return $template;
        });
    }
}
