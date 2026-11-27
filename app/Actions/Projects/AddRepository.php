<?php

namespace App\Actions\Projects;

use App\Jobs\SyncGitHubRepository;
use App\Models\Project;
use App\Models\Repository;
use App\Services\GitHub\GitHubClient;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Associates a GitHub repository ("owner/name" or its github.com URL).
 * When the GitHub integration is enabled, a first synchronization is queued.
 */
class AddRepository
{
    public function handle(Project $project, string $input): Repository
    {
        $fullName = Str::of(trim($input))
            ->replaceMatches('#^(https?://)?(www\.)?github\.com/#i', '')
            ->replaceMatches('#(\.git)?/*$#', '')
            ->value();

        Validator::make(['repository' => $fullName], [
            'repository' => ['required', 'max:200', 'regex:#^[A-Za-z0-9](?:[A-Za-z0-9-]{0,38})/[A-Za-z0-9._-]{1,100}$#'],
        ], ['repository.regex' => __('Use the owner/repository format, e.g. freedev/hub.')])->validate();

        if ($project->repositories()->whereRaw('lower(full_name) = ?', [strtolower($fullName)])->exists()) {
            throw ValidationException::withMessages(['repository' => __('This repository is already linked.')]);
        }

        $repository = $project->repositories()->create(['provider' => 'github', 'full_name' => $fullName]);

        if (app(GitHubClient::class)->enabled()) {
            SyncGitHubRepository::dispatch($repository, 'linked')->afterCommit();
        }

        return $repository;
    }
}
