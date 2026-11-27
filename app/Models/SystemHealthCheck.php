<?php

namespace App\Models;

use App\Enums\HealthStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['check', 'status', 'summary', 'meta', 'checked_at'])]
class SystemHealthCheck extends Model
{
    public $timestamps = false;

    protected function casts(): array
    {
        return ['status' => HealthStatus::class, 'meta' => 'array', 'checked_at' => 'datetime'];
    }
}
