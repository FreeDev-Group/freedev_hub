<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['resource_id', 'type', 'value'])]
class ResourceVisibility extends Model
{
    public $timestamps = false;
}
