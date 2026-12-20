<?php

namespace App\Actions\Onboarding;

use App\Enums\OnboardingCheck;
use App\Enums\OnboardingStepMode;
use App\Models\OnboardingStep;
use App\Models\User;
use App\Services\System\AuditLogger;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

/**
 * Configures the onboarding checklist. Automatic steps need a platform check (one step per check);
 * mentee and mentor steps are confirmed manually. Steps are archived rather than deleted.
 */
class SaveOnboardingStep
{
    /**
     * @param  array<string, mixed>  $input
     */
    public function handle(User $actor, ?OnboardingStep $step, array $input): OnboardingStep
    {
        $data = Validator::make($input, [
            'title' => ['required', 'string', 'max:160'],
            'description' => ['nullable', 'string', 'max:2000'],
            'mode' => ['required', Rule::enum(OnboardingStepMode::class)],
            'check_key' => ['nullable', Rule::requiredIf(($input['mode'] ?? null) === OnboardingStepMode::Automatic->value), Rule::enum(OnboardingCheck::class),
                Rule::unique(OnboardingStep::class, 'check_key')->ignore($step?->id)],
            'is_required' => ['boolean'],
        ], attributes: ['check_key' => __('platform check')])->validate();

        $mode = OnboardingStepMode::from($data['mode']);
        $values = [
            'title' => $data['title'],
            'description' => ($data['description'] ?? null) ?: null,
            'mode' => $mode,
            'check_key' => $mode === OnboardingStepMode::Automatic ? $data['check_key'] : null,
            'is_required' => (bool) ($data['is_required'] ?? true),
        ];

        $step = $step ? tap($step)->update($values) : OnboardingStep::create($values + ['position' => (int) OnboardingStep::max('position') + 1]);
        app(AuditLogger::class)->record('onboarding_step.saved', $step, ['title' => $step->title], $actor);

        return $step;
    }
}
