<?php

namespace App\Services\Communication;

use App\Enums\ConversationType;
use App\Enums\Feature;
use App\Enums\Permission;
use App\Enums\PlanStatus;
use App\Enums\ProjectRole;
use App\Enums\Role;
use App\Models\Conversation;
use App\Models\DevelopmentPlan;
use App\Models\Mentorship;
use App\Models\ProjectMember;
use App\Models\User;
use App\Services\System\Features;
use Illuminate\Database\Eloquent\Builder;

/**
 * Who may talk to whom, and who may read or post in a conversation. Everything is derived from
 * current records (active mentorships, project membership, cohort membership, roles), so access
 * follows reassignments and membership changes immediately.
 *
 * Direct messages:
 * - administrators ↔ any organizational user;
 * - mentors ↔ mentors;
 * - a mentor ↔ their active mentees;
 * - members of the same open project (not pedagogically closed).
 * Participants keep reading the history of their own direct conversations; sending requires the
 * relationship to still exist.
 *
 * Channels: project members (leads manage), the cohort's members and the mentors of its mentees
 * (mentors manage). Moderators (administrators) may open organizational channels; they never get
 * access to direct conversations or development plan discussions.
 *
 * Super administrators manage technical settings only and have no messaging access.
 */
class CommunicationAccess
{
    public function __construct(protected Features $features) {}

    public function enabled(): bool
    {
        return $this->features->enabled(Feature::Communication);
    }

    public function canMessage(User $user): bool
    {
        return $this->enabled() && $user->is_active && $user->can(Permission::UseMessaging->value);
    }

    public function isModerator(User $user): bool
    {
        return $this->enabled() && $user->is_active && $user->can(Permission::ModerateCommunication->value);
    }

    // ── Direct messages ────────────────────────────────────────────────────

    /**
     * People the user may start (or continue) a direct conversation with.
     *
     * @return Builder<User>
     */
    public function contacts(User $user): Builder
    {
        $query = User::query()->active()->whereKeyNot($user->id)
            ->whereHas('roles.permissions', fn ($q) => $q->where('name', Permission::UseMessaging->value));

        if (! $this->canMessage($user)) {
            return $query->whereRaw('1 = 0');
        }

        if ($user->hasRoleEnum(Role::Admin)) {
            return $query;
        }

        $isMentor = $user->hasRoleEnum(Role::Mentor);

        return $query->where(function (Builder $q) use ($user, $isMentor) {
            $q->whereHas('roles', fn ($r) => $r->where('name', Role::Admin->value))
                ->orWhereIn('id', ProjectMember::query()
                    ->whereIn('project_id', ProjectMember::query()->where('user_id', $user->id)
                        ->whereHas('project', fn ($p) => $p->whereNull('closed_at'))->select('project_id'))
                    ->select('user_id'))
                ->orWhereIn('id', Mentorship::active()->where('mentee_id', $user->id)->select('mentor_id'));

            if ($isMentor) {
                $q->orWhereHas('roles', fn ($r) => $r->where('name', Role::Mentor->value))
                    ->orWhereIn('id', Mentorship::active()->where('mentor_id', $user->id)->select('mentee_id'));
            }
        });
    }

    public function canDirectMessage(User $from, User $to): bool
    {
        return $from->isNot($to) && $this->contacts($from)->whereKey($to->id)->exists();
    }

    // ── Conversations ──────────────────────────────────────────────────────

    public function canView(User $user, Conversation $conversation): bool
    {
        if (! $this->enabled() || ! $user->is_active) {
            return false;
        }

        return match ($conversation->type) {
            ConversationType::Direct => $conversation->participants()->where('user_id', $user->id)->exists(),
            ConversationType::Plan => $this->canMessage($user) && $this->inPlan($user, $conversation),
            default => $this->isModerator($user) || ($this->canMessage($user) && $this->isChannelMember($user, $conversation)),
        };
    }

    public function canPost(User $user, Conversation $conversation): bool
    {
        if (! $this->canMessage($user) || $conversation->isArchived()) {
            return false;
        }

        return match ($conversation->type) {
            ConversationType::Direct => ($other = $conversation->counterpart($user)) !== null
                && $this->canView($user, $conversation) && $this->canDirectMessage($user, $other),
            ConversationType::Plan => $this->inPlan($user, $conversation)
                && $conversation->plan?->status !== PlanStatus::Archived,
            default => ($this->isChannelMember($user, $conversation) || ($conversation->type === ConversationType::Cohort && $this->isModerator($user)))
                && (! $conversation->kind?->managersOnly() || $this->canManage($user, $conversation)),
        };
    }

    /**
     * Channel settings, pinned messages, custom channels: project leads, mentors of the cohort,
     * moderators. In direct and plan conversations both participants may pin messages.
     */
    public function canManage(User $user, Conversation $conversation): bool
    {
        if (! $this->canView($user, $conversation)) {
            return false;
        }

        return match ($conversation->type) {
            ConversationType::Project => $this->isModerator($user) || $this->isProjectLead($user, (int) $conversation->project_id),
            ConversationType::Cohort => $this->isModerator($user) || $this->managesCohort($user, (int) $conversation->cohort_id),
            default => true,
        };
    }

    public function canCreateChannel(User $user, ConversationType $type, int $scopeId): bool
    {
        if (! $this->canMessage($user) && ! $this->isModerator($user)) {
            return false;
        }

        return match ($type) {
            ConversationType::Project => $this->isModerator($user) || $this->isProjectLead($user, $scopeId),
            ConversationType::Cohort => $this->isModerator($user) || $this->managesCohort($user, $scopeId),
            default => false,
        };
    }

    /**
     * Conversations shown in the user's workspace, unread counters and search: their direct
     * conversations and the channels and plan discussions they belong to (not every organizational
     * channel a moderator could open).
     *
     * @return Builder<Conversation>
     */
    public function memberConversations(User $user): Builder
    {
        $query = Conversation::query();

        if (! $this->canMessage($user)) {
            return $query->whereRaw('1 = 0');
        }

        $cohortIds = $this->cohortIds($user);
        $planIds = $this->planIds($user);

        return $query->where(function (Builder $q) use ($user, $cohortIds, $planIds) {
            $q->where(fn ($q) => $q->where('conversations.type', ConversationType::Direct->value)
                ->whereIn('conversations.id', fn ($s) => $s->select('conversation_id')->from('conversation_participants')->where('user_id', $user->id)))
                ->orWhere(fn ($q) => $q->where('conversations.type', ConversationType::Project->value)
                    ->whereIn('conversations.project_id', ProjectMember::query()->where('user_id', $user->id)->select('project_id')))
                ->orWhere(fn ($q) => $q->where('conversations.type', ConversationType::Cohort->value)->whereIn('conversations.cohort_id', $cohortIds))
                ->orWhere(fn ($q) => $q->where('conversations.type', ConversationType::Plan->value)->whereIn('conversations.development_plan_id', $planIds));
        });
    }

    // ── Membership helpers ─────────────────────────────────────────────────

    public function isChannelMember(User $user, Conversation $conversation): bool
    {
        return match ($conversation->type) {
            ConversationType::Project => ProjectMember::where('project_id', $conversation->project_id)->where('user_id', $user->id)->exists(),
            ConversationType::Cohort => in_array((int) $conversation->cohort_id, $this->cohortIds($user), true),
            default => false,
        };
    }

    public function isProjectLead(User $user, int $projectId): bool
    {
        return ProjectMember::where('project_id', $projectId)->where('user_id', $user->id)->where('role', ProjectRole::Lead->value)->exists();
    }

    /** Mentors belonging to the cohort or mentoring one of its mentees. */
    public function managesCohort(User $user, int $cohortId): bool
    {
        return $user->hasRoleEnum(Role::Mentor) && in_array($cohortId, $this->cohortIds($user), true);
    }

    /**
     * Cohorts whose channels the user belongs to: their own cohort and, for mentors, the cohorts of
     * their active mentees.
     *
     * @return list<int>
     */
    public function cohortIds(User $user): array
    {
        $ids = $user->cohort_id ? [(int) $user->cohort_id] : [];

        if ($user->hasRoleEnum(Role::Mentor)) {
            $ids = array_merge($ids, User::query()
                ->whereIn('id', Mentorship::active()->where('mentor_id', $user->id)->select('mentee_id'))
                ->whereNotNull('cohort_id')->distinct()->pluck('cohort_id')->map(fn ($id) => (int) $id)->all());
        }

        return array_values(array_unique($ids));
    }

    /**
     * Plan discussions are private to the mentee (shared plans only) and their active mentor.
     * Administrators who monitor plans do not read these discussions.
     *
     * @return Builder<DevelopmentPlan>
     */
    protected function planIds(User $user): Builder
    {
        return DevelopmentPlan::query()->select('id')->where(function ($q) use ($user) {
            $q->where(fn ($q) => $q->where('mentee_id', $user->id)->where('status', '!=', PlanStatus::Draft->value))
                ->orWhereIn('mentee_id', Mentorship::active()->where('mentor_id', $user->id)->select('mentee_id'));
        });
    }

    protected function inPlan(User $user, Conversation $conversation): bool
    {
        $plan = $conversation->loadMissing('plan.mentee')->plan;

        if ($plan === null) {
            return false;
        }

        return $user->id === $plan->mentee_id
            ? $plan->status !== PlanStatus::Draft
            : $user->can('manageGoals', $plan->mentee);
    }
}
