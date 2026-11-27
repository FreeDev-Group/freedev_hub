<?php

namespace App\Livewire\System;

use App\Enums\Feature;
use App\Livewire\Concerns\ConfirmsPassword;
use App\Models\SystemSetting;
use App\Services\System\AuditLogger;
use App\Services\System\Features as FeatureService;
use Flux\Flux;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Livewire\Component;

class Features extends Component
{
    use ConfirmsPassword;

    public function mount(): void
    {
        $this->authorize('manage', SystemSetting::class);
    }

    public function toggle(string $key, FeatureService $features, AuditLogger $audit): void
    {
        $this->authorize('manage', SystemSetting::class);
        if (! $this->passwordConfirmed()) {
            return;
        }

        $feature = Feature::tryFrom($key) ?? abort(404);
        $enabled = ! $features->enabled($feature);
        $features->set($feature, $enabled, Auth::user());
        $audit->record('features.'.($enabled ? 'enabled' : 'disabled'), null, ['feature' => $feature->value]);

        Flux::toast($enabled ? __(':feature enabled.', ['feature' => $feature->label()]) : __(':feature disabled. Existing data is kept.', ['feature' => $feature->label()]), variant: 'success');
    }

    public function render(FeatureService $features): View
    {
        return view('livewire.system.features', [
            'features' => collect(Feature::cases())->map(fn (Feature $f) => ['feature' => $f, 'enabled' => $features->enabled($f)]),
        ])->title(__('Feature management'));
    }
}
