<?php

namespace App\Services\Search;

use App\Enums\Feature;
use App\Enums\Permission;
use App\Enums\ProjectRole;
use App\Enums\Role;
use App\Models\Cohort;
use App\Models\Message;
use App\Models\Project;
use App\Models\ProjectEvaluation;
use App\Models\Resource;
use App\Models\Skill;
use App\Models\Task;
use App\Models\Training;
use App\Models\User;
use App\Services\Communication\CommunicationAccess;
use App\Services\System\Features;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Database-backed global search. Each category is scoped to what the user
 * is authorized to see and limited to a few results.
 */
class GlobalSearch
{
    public const MIN_LENGTH = 2;

    /**
     * @return list<array{key: string, label: string, items: list<array{title: string, subtitle: ?string, url: string, icon: string}>}>
     */
    public function search(User $user, string $term, int $limit = 5): array
    {
        $term = trim($term);

        if (mb_strlen($term) < self::MIN_LENGTH) {
            return [];
        }

        $like = '%'.addcslashes($term, '\\%_').'%';

        $groups = [
            'people' => [__('People'), fn () => $this->people($user, $like, $limit)],
            'cohorts' => [__('Cohorts'), fn () => $this->cohorts($user, $like, $limit)],
            'projects' => [__('Projects'), fn () => $this->projects($user, $like, $limit)],
            'tasks' => [__('Tasks'), fn () => $this->tasks($user, $like, $limit)],
            'training' => [__('Training'), fn () => $this->trainings($user, $like, $limit)],
            'skills' => [__('Competencies'), fn () => $this->skills($user, $like, $limit)],
            'evaluations' => [__('Published evaluations'), fn () => $this->evaluations($user, $like, $limit)],
            'resources' => [__('Resources'), fn () => $this->resources($user, $like, $limit)],
            'messages' => [__('Messages'), fn () => $this->messages($user, $like, $limit)],
        ];

        $results = [];

        foreach ($groups as $key => [$label, $resolver]) {
            $items = $resolver()->values()->all();

            if ($items !== []) {
                $results[] = ['key' => $key, 'label' => $label, 'items' => $items];
            }
        }

        return $results;
    }

    protected function people(User $user, string $like, int $limit): Collection
    {
        $matches = fn (Builder $q) => $q->where(fn ($q) => $q->where('name', 'like', $like)->orWhere('email', 'like', $like));

        if ($user->can(Permission::ManageUsers->value)) {
            return User::query()->tap($matches)
                ->whereDoesntHave('roles', fn ($q) => $q->where('name', Role::SuperAdmin->value))
                ->with('roles')->orderBy('name')->limit($limit)->get()
                ->map(fn (User $u) => $this->item(
                    $u->name,
                    collect([$u->primaryRole()?->label(), $u->email])->filter()->implode(' · '),
                    $u->primaryRole() === Role::Mentee ? route('mentees.show', $u) : route('admin.users.edit', $u),
                    'user',
                ));
        }

        if ($user->can(Permission::ManageMentees->value)) {
            return User::query()->tap($matches)
                ->whereHas('activeMentorship', fn ($q) => $q->where('mentor_id', $user->id))
                ->orderBy('name')->limit($limit)->get()
                ->map(fn (User $u) => $this->item($u->name, __('Mentee').' · '.$u->email, route('mentees.show', $u), 'user'));
        }

        return collect();
    }

    /**
     * Messages of the user's own conversations and channels (never conversations a moderator
     * could merely open).
     */
    protected function messages(User $user, string $like, int $limit): Collection
    {
        $access = app(CommunicationAccess::class);

        if (! $access->canMessage($user)) {
            return collect();
        }

        return Message::query()
            ->whereIn('conversation_id', $access->memberConversations($user)->select('conversations.id'))
            ->whereNull('deleted_at')->where('body', 'like', $like)
            ->with(['author:id,name', 'conversation.users:id,name', 'conversation.plan:id,title', 'conversation.project:id,name', 'conversation.cohort:id,name'])
            ->latest('id')->limit($limit)->get()
            ->map(fn (Message $m) => $this->item(
                Str::limit($m->body, 80),
                collect([$m->author?->name, $m->conversation->title($user)])->filter()->implode(' · '),
                route('messages.index', ['conversation' => $m->conversation_id, 'message' => $m->id]),
                'chat-bubble-left-right',
            ));
    }

    protected function cohorts(User $user, string $like, int $limit): Collection
    {
        if (! $user->can('viewAny', Cohort::class)) {
            return collect();
        }

        return Cohort::where('name', 'like', $like)->orderBy('name')->limit($limit)->get()
            ->map(fn (Cohort $c) => $this->item($c->name, $c->status->label(), route('admin.cohorts.index', ['search' => $c->name]), 'rectangle-group'));
    }

    /**
     * @return Builder<Project>
     */
    protected function visibleProjects(User $user): Builder
    {
        return Project::query()->unless(
            $user->can(Permission::ViewAllProjects->value),
            fn ($q) => $q->forMember($user),
        );
    }

    protected function projects(User $user, string $like, int $limit): Collection
    {
        if (! $user->can(Permission::ViewProjects->value)) {
            return collect();
        }

        return $this->visibleProjects($user)->where('name', 'like', $like)->orderBy('name')->limit($limit)->get()
            ->map(fn (Project $p) => $this->item($p->name, $p->status->label(), route('projects.show', $p), 'folder'));
    }

    protected function tasks(User $user, string $like, int $limit): Collection
    {
        if (! $user->can(Permission::ViewProjects->value)) {
            return collect();
        }

        return Task::query()
            ->whereIn('project_id', $this->visibleProjects($user)->select('id'))
            ->where('title', 'like', $like)
            ->with('project:id,name')
            ->latest('updated_at')->limit($limit)->get()
            ->map(fn (Task $t) => $this->item($t->title, $t->project->name.' · '.$t->status->label(), route('projects.show', ['project' => $t->project_id, 'task' => $t->id]), 'check-circle'));
    }

    protected function trainings(User $user, string $like, int $limit): Collection
    {
        if (! $user->can('viewAny', Training::class)) {
            return collect();
        }

        return Training::available()->where('title', 'like', $like)->orderBy('title')->limit($limit)->get()
            ->map(fn (Training $t) => $this->item($t->title, $t->type->label(), route('trainings.index', ['tab' => 'catalog', 'search' => $t->title]), 'academic-cap'));
    }

    protected function skills(User $user, string $like, int $limit): Collection
    {
        if (! $user->can(Permission::ManageSkills->value)) {
            return collect();
        }

        return Skill::where('name', 'like', $like)->with('category:id,name')->orderBy('name')->limit($limit)->get()
            ->map(fn (Skill $s) => $this->item($s->name, $s->category?->name, route('admin.skills.index', ['search' => $s->name]), 'puzzle-piece'));
    }

    protected function evaluations(User $user, string $like, int $limit): Collection
    {
        $query = ProjectEvaluation::published()
            ->where(fn ($q) => $q
                ->whereHas('project', fn ($p) => $p->where('name', 'like', $like))
                ->orWhereHas('mentee', fn ($m) => $m->where('name', 'like', $like)));

        match (true) {
            $user->can(Permission::ViewAllProjects->value) => null,
            $user->hasRoleEnum(Role::Mentor) => $query->where(fn ($q) => $q
                ->whereHas('project.memberships', fn ($m) => $m->where('user_id', $user->id)->where('role', ProjectRole::Lead))
                ->orWhereIn('mentee_id', $user->mentorMentorships()->active()->select('mentee_id'))),
            default => $query->where('mentee_id', $user->id),
        };

        return $query->with(['project:id,name,status,closed_at', 'mentee:id,name'])->latest('published_at')->limit($limit)->get()
            ->filter(fn (ProjectEvaluation $e) => $user->can('view', $e))
            ->map(fn (ProjectEvaluation $e) => $this->item(
                $e->mentee->name.' — '.$e->project->name,
                __('Score :score / 100', ['score' => number_format((float) $e->final_score, 1)]),
                route('evaluations.show', $e),
                'clipboard-document-check',
            ));
    }

    protected function resources(User $user, string $like, int $limit): Collection
    {
        if (! $user->can(Permission::ViewResources->value) || ! app(Features::class)->enabled(Feature::ResourceCenter)) {
            return collect();
        }

        return Resource::visibleTo($user)
            ->where(fn ($q) => $q->where('title', 'like', $like)->orWhere('description', 'like', $like))
            ->with('category:id,name')->orderBy('title')->limit($limit)->get()
            ->map(fn (Resource $r) => $this->item($r->title, $r->category?->name, route('resources.index', ['search' => $r->title]), 'book-open'));
    }

    /**
     * @return array{title: string, subtitle: ?string, url: string, icon: string}
     */
    protected function item(string $title, ?string $subtitle, string $url, string $icon): array
    {
        return compact('title', 'subtitle', 'url', 'icon');
    }
}
