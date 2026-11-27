<?php

namespace App\Models;

use App\Enums\GitHubActivityType;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Table('github_activities')]
#[Fillable(['repository_id', 'type', 'external_id', 'number', 'actor_github_id', 'actor_login', 'title', 'state', 'url', 'occurred_at'])]
class GitHubActivity extends Model
{
    protected function casts(): array
    {
        return [
            'type' => GitHubActivityType::class,
            'occurred_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Repository, $this> */
    public function repository(): BelongsTo
    {
        return $this->belongsTo(Repository::class);
    }

    /** @return BelongsTo<GitHubAccount, $this> */
    public function account(): BelongsTo
    {
        return $this->belongsTo(GitHubAccount::class, 'actor_github_id', 'github_id');
    }
}
