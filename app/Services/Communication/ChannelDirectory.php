<?php

namespace App\Services\Communication;

use App\Enums\ChannelKind;
use App\Enums\ConversationType;
use App\Enums\Role;
use App\Models\Cohort;
use App\Models\Conversation;
use App\Models\DevelopmentPlan;
use App\Models\Mentorship;
use App\Models\Project;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Collection;

/**
 * Default channels of projects and cohorts (created on demand, idempotent through unique
 * (scope, slug) keys) and the audience of every conversation.
 */
class ChannelDirectory
{
    public function __construct(protected CommunicationAccess $access) {}

    /**
     * Creates the missing default channels of every project and cohort the user belongs to.
     */
    public function ensureFor(User $user): void
    {
        if (! $this->access->canMessage($user)) {
            return;
        }

        $user->projects()->select('projects.id')->get()->each(fn (Project $p) => $this->ensureProject($p));
        foreach ($this->access->cohortIds($user) as $cohortId) {
            $this->ensureCohort($cohortId);
        }
    }

    public function ensureProject(Project $project): void
    {
        $this->ensureDefaults(ConversationType::Project, 'project_id', $project->id);
    }

    public function ensureCohort(Cohort|int $cohort): void
    {
        $this->ensureDefaults(ConversationType::Cohort, 'cohort_id', $cohort instanceof Cohort ? $cohort->id : $cohort);
    }

    /** The project's general channel (created if missing). */
    public function projectGeneral(Project $project): Conversation
    {
        $this->ensureProject($project);

        return Conversation::where('project_id', $project->id)->where('slug', ChannelKind::General->value)->firstOrFail();
    }

    protected function ensureDefaults(ConversationType $type, string $column, int $id): void
    {
        $kinds = ChannelKind::defaultsFor($type);
        $existing = Conversation::where($column, $id)->whereIn('slug', array_map(fn ($k) => $k->value, $kinds))->pluck('slug')->all();

        foreach ($kinds as $kind) {
            if (in_array($kind->value, $existing, true)) {
                continue;
            }

            try {
                Conversation::create([
                    'type' => $type, 'kind' => $kind, 'slug' => $kind->value, $column => $id,
                    'name' => $kind->label(), 'is_default' => true,
                ]);
            } catch (UniqueConstraintViolationException) {
                // Created concurrently by another request.
            }
        }
    }

    /**
     * Active people who can read the conversation (moderators excluded: they are not members).
     *
     * @return Collection<int, User>
     */
    public function audience(Conversation $conversation): Collection
    {
        $users = match ($conversation->type) {
            ConversationType::Direct => User::whereIn('id', $conversation->participants()->select('user_id'))->get(),
            ConversationType::Project => User::whereIn('id', fn ($q) => $q->select('user_id')->from('project_members')->where('project_id', $conversation->project_id))->get(),
            ConversationType::Cohort => $this->cohortAudience((int) $conversation->cohort_id),
            ConversationType::Plan => $this->planAudience($conversation->loadMissing('plan')->plan),
        };

        return $users->filter(fn (User $u) => $this->access->canMessage($u))->values();
    }

    /** @return Collection<int, User> */
    protected function cohortAudience(int $cohortId): Collection
    {
        return User::query()
            ->where('cohort_id', $cohortId)
            ->orWhere(fn ($q) => $q->whereHas('roles', fn ($r) => $r->where('name', Role::Mentor->value))
                ->whereIn('id', Mentorship::active()->whereIn('mentee_id', User::where('cohort_id', $cohortId)->select('id'))->select('mentor_id')))
            ->get();
    }

    /** @return Collection<int, User> */
    protected function planAudience(?DevelopmentPlan $plan): Collection
    {
        if ($plan === null) {
            return collect();
        }

        return User::whereKey($plan->mentee_id)
            ->orWhereIn('id', Mentorship::active()->where('mentee_id', $plan->mentee_id)->select('mentor_id'))
            ->get()
            ->filter(fn (User $u) => $u->id !== $plan->mentee_id || $plan->status->value !== 'draft')
            ->values();
    }
}
