<?php

namespace App\Services\System;

use App\Enums\Feature;
use App\Models\FeatureFlag;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Throwable;

/**
 * Optional module availability. Without a stored flag a module uses its default (Feature::enabledByDefault).
 */
class Features
{
    private const CACHE_KEY = 'feature_flags.v1';

    /** @var array<string, bool>|null */
    private ?array $flags = null;

    public function enabled(Feature $feature): bool
    {
        return $this->flags()[$feature->value] ?? $feature->enabledByDefault();
    }

    public function set(Feature $feature, bool $enabled, ?User $actor): void
    {
        FeatureFlag::updateOrCreate(['key' => $feature->value], ['enabled' => $enabled, 'updated_by' => $actor?->id]);
        $this->flags = null;
        Cache::forget(self::CACHE_KEY);
    }

    /**
     * @return array<string, bool>
     */
    private function flags(): array
    {
        try {
            return $this->flags ??= Cache::rememberForever(self::CACHE_KEY, fn () => FeatureFlag::pluck('enabled', 'key')->map(fn ($v) => (bool) $v)->all());
        } catch (Throwable) {
            return $this->flags = [];
        }
    }
}
