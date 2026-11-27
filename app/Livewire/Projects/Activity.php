<?php

namespace App\Livewire\Projects;

use App\Enums\GitHubActivityType;
use App\Models\Project;
use App\Services\GitHub\GitHubStats;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * GitHub activity indicators for a project (any project viewer). Read-only.
 */
class Activity extends Component
{
    #[Locked]
    public Project $project;

    public function mount(Project $project): void
    {
        $this->authorize('view', $project);
        $this->project = $project;
    }

    public function render(GitHubStats $stats): View
    {
        $this->authorize('view', $this->project);

        return view('livewire.projects.activity', $stats->forProject($this->project) + [
            'types' => GitHubActivityType::cases(),
            'repositories' => $this->project->repositories()->orderBy('full_name')->get(),
        ]);
    }
}
