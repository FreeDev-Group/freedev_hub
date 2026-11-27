<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Model;

/**
 * Raw storage. Read and write through App\Services\System\SystemSettings.
 */
#[Fillable(['key', 'value', 'previous_value', 'is_encrypted', 'updated_by'])]
#[Hidden(['value', 'previous_value'])]
class SystemSetting extends Model
{
    protected function casts(): array
    {
        return ['is_encrypted' => 'boolean'];
    }
}
