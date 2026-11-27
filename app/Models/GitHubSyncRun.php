<?php

namespace App\Models;

use App\Enums\SyncStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Table('github_sync_runs')]
#[Fillable(['repository_id', 'repository_name', 'trigger', 'status', 'counts', 'error', 'started_at', 'finished_at'])]
class GitHubSyncRun extends Model
{
    public $timestamps = false;

    protected function casts(): array
    {
        return [
            'status' => SyncStatus::class,
            'counts' => 'array',
            'started_at' => 'datetime',
            'finished_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Repository, $this> */
    public function repository(): BelongsTo
    {
        return $this->belongsTo(Repository::class);
    }
}
