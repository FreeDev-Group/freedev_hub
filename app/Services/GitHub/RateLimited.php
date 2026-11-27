<?php

namespace App\Services\GitHub;

class RateLimited extends GitHubException
{
    public function __construct(public readonly int $retryAfter)
    {
        parent::__construct(__('GitHub API rate limit reached; retrying in :seconds s.', ['seconds' => $retryAfter]), 429);
    }
}
