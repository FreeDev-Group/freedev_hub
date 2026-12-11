<?php

namespace App\Livewire\Projects;

use App\Actions\Projects\AddProjectMember;
use App\Actions\Projects\AddRepository;
use App\Actions\Projects\RemoveProjectMember;
use App\Actions\Projects\SaveProject;
use App\Enums\ProjectRole;
use App\Enums\ProjectStatus;
use App\Enums\Role;
use App\Jobs\SyncGitHubRepository;
use App\Models\Project;
use App\Models\User;
use App\Services\GitHub\GitHubClient;
use Flux\Flux;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Component;

class Settings extends Component
{
    #[Locked]
    public Project $project;

    public string $name = '';

    public string $description = '';

    public string $status = '';

    public string $starts_on = '';

    public string $due_on = '';

    public string $member_id = '';

    public string $member_role = 'member';

    public string $repository = '';

    public function mount(Project $project): void
    {
        $this->authorize('manage', $project);
        $this->project = $project;

        $this->name = $project->name;
        $this->description = (string) $project->description;
        $this->status = $project->status->value;
        $this->starts_on = (string) $project->starts_on?->toDateString();
        $this->due_on = (string) $project->due_on?->toDateString();
    }

    public function save(SaveProject $action): void
    {
        $this->authorize('manage', $this->project);
        $this->resetErrorBag();

        $action->handle(Auth::user(), $this->project, [
            'name' => $this->name,
            'description' => $this->description,
            'status' => $this->status,
            'starts_on' => $this->starts_on,
            'due_on' => $this->due_on,
        ]);

        $this->dispatch('project-updated');
        Flux::toast(__('Project updated.'), variant: 'success');
    }

    public function addMember(AddProjectMember $action): void
    {
        $this->authorize('manage', $this->project);
        $this->resetErrorBag();

        $user = User::find($this->member_id) ?? throw ValidationException::withMessages(['member_id' => __('Select a person to add.')]);
        $action->handle(Auth::user(), $this->project, $user, ProjectRole::tryFrom($this->member_role) ?? ProjectRole::Member);

        $this->reset('member_id');
        $this->dispatch('project-updated');
        Flux::toast(__(':name added to the project.', ['name' => $user->name]), variant: 'success');
    }

    public function removeMember(int $membershipId, RemoveProjectMember $action): void
    {
        $this->authorize('manage', $this->project);
        $this->resetErrorBag();

        $action->handle($this->project->memberships()->findOrFail($membershipId), Auth::user());
        $this->dispatch('project-updated');
    }

    public function addRepository(AddRepository $action): void
    {
        $this->authorize('manage', $this->project);
        $this->resetErrorBag();

        $action->handle($this->project, $this->repository);
        $this->reset('repository');
        $this->dispatch('project-updated');
    }

    public function syncRepository(int $id, GitHubClient $client): void
    {
        $this->authorize('manage', $this->project);
        $repository = $this->project->repositories()->findOrFail($id);

        if (! $client->enabled()) {
            Flux::toast(__('The GitHub integration is not enabled.'), variant: 'danger');

            return;
        }

        SyncGitHubRepository::dispatch($repository, 'manual');
        Flux::toast(__('Synchronization of :name queued.', ['name' => $repository->full_name]), variant: 'success');
    }

    public function removeRepository(int $id): void
    {
        $this->authorize('manage', $this->project);
        $this->project->repositories()->findOrFail($id)->delete();
        $this->dispatch('project-updated');
    }

    public function render(): View
    {
        $memberIds = $this->project->memberships()->pluck('user_id');
        $role = $this->member_role === ProjectRole::Lead->value ? Role::Mentor : Role::Mentee;

        return view('livewire.projects.settings', [
            'memberships' => $this->project->memberships()->with('user.cohort')->get()->sortBy(fn ($m) => [$m->role !== ProjectRole::Lead, $m->user->name]),
            'candidates' => User::active()->role($role->value)->whereNotIn('id', $memberIds)->orderBy('name')->get(['id', 'name']),
            'repositories' => $this->project->repositories()->orderBy('full_name')->get(),
            'statuses' => ProjectStatus::cases(),
            'githubEnabled' => app(GitHubClient::class)->enabled(),
        ]);
    }
}
