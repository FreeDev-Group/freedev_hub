<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Model;

/**
 * Encrypted at rest and readable only by its author (MeetingPolicy::viewPrivateNote).
 */
#[Fillable(['meeting_id', 'author_id', 'body'])]
#[Hidden(['body'])]
class MeetingPrivateNote extends Model
{
    protected function casts(): array
    {
        return ['body' => 'encrypted'];
    }
}
