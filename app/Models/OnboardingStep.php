<?php

namespace App\Models;

use App\Enums\OnboardingCheck;
use App\Enums\OnboardingStepMode;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * A configurable onboarding checklist entry. Steps are archived, never deleted once used,
 * so recorded completions keep their meaning.
 */
#[Fillable(['key', 'title', 'description', 'mode', 'check_key', 'is_required', 'position', 'archived_at'])]
class OnboardingStep extends Model
{
    protected function casts(): array
    {
        return [
            'mode' => OnboardingStepMode::class,
            'check_key' => OnboardingCheck::class,
            'is_required' => 'boolean',
            'archived_at' => 'datetime',
        ];
    }

    /** @param Builder<OnboardingStep> $query */
    public function scopeAvailable(Builder $query): void
    {
        $query->whereNull('archived_at');
    }

    /** @param Builder<OnboardingStep> $query */
    public function scopeOrdered(Builder $query): void
    {
        $query->orderBy('position')->orderBy('id');
    }

    /** The GitHub step only applies when the mentee's learning path needs GitHub. */
    public function appliesTo(MenteeOnboarding $onboarding): bool
    {
        return $this->check_key !== OnboardingCheck::GitHubConnected || $onboarding->requires_github;
    }
}
