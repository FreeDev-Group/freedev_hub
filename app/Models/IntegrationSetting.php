<?php

namespace App\Models;

use App\Enums\HealthStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['provider', 'enabled', 'config', 'secrets', 'status', 'status_message', 'last_checked_at', 'updated_by'])]
#[Hidden(['secrets'])]
class IntegrationSetting extends Model
{
    protected function casts(): array
    {
        return [
            'enabled' => 'boolean',
            'config' => 'array',
            'secrets' => 'encrypted:array',
            'status' => HealthStatus::class,
            'last_checked_at' => 'datetime',
        ];
    }

    public function hasSecret(string $key): bool
    {
        return filled($this->secrets[$key] ?? null);
    }
}
