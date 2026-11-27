<?php

namespace App\Actions\Projects;

use App\Models\Project;
use App\Models\Repository;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Associates a GitHub repository ("owner/name" or its github.com URL).
 * Synchronization is handled by the GitHub integration.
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

        if ($project->repositories()->where('full_name', $fullName)->exists()) {
            throw ValidationException::withMessages(['repository' => __('This repository is already linked.')]);
        }

        return $project->repositories()->create(['provider' => 'github', 'full_name' => $fullName]);
    }
}
