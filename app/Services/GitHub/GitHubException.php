<?php

namespace App\Services\GitHub;

use RuntimeException;

/**
 * A GitHub failure whose message is safe to store and display (no tokens, no response bodies).
 */
class GitHubException extends RuntimeException
{
    public function __construct(string $message, public readonly ?int $status = null)
    {
        parent::__construct($message);
    }
}
