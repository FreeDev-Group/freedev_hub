<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['key', 'enabled', 'updated_by'])]
class FeatureFlag extends Model
{
    protected function casts(): array
    {
        return ['enabled' => 'boolean'];
    }
}
