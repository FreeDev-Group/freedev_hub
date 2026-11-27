<?php

namespace App\Models;

use App\Enums\SyncStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['project_id', 'provider', 'full_name'])]
class Repository extends Model
{
    protected function casts(): array
    {
        return [
            'is_private' => 'boolean',
            'sync_status' => SyncStatus::class,
            'last_synced_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Project, $this> */
    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    /** @return HasMany<GitHubActivity, $this> */
    public function activities(): HasMany
    {
        return $this->hasMany(GitHubActivity::class);
    }

    /** @return HasMany<GitHubSyncRun, $this> */
    public function syncRuns(): HasMany
    {
        return $this->hasMany(GitHubSyncRun::class);
    }

    public function url(): string
    {
        return 'https://github.com/'.$this->full_name;
    }
}
