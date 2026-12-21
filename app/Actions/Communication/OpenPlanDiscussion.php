<?php

namespace App\Actions\Communication;

use App\Enums\ConversationType;
use App\Models\Conversation;
use App\Models\DevelopmentPlan;
use App\Models\User;
use App\Services\Communication\CommunicationAccess;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\UniqueConstraintViolationException;

/**
 * The discussion of a development plan, between the mentee and their active mentor. It is not the
 * plan's feedback thread (development_plan_notes) and never changes the plan or its progress.
 */
class OpenPlanDiscussion
{
    public function __construct(protected CommunicationAccess $access) {}

    public function handle(User $user, DevelopmentPlan $plan): Conversation
    {
        try {
            $conversation = Conversation::firstOrCreate(
                ['development_plan_id' => $plan->id],
                ['type' => ConversationType::Plan, 'created_by' => $user->id],
            );
        } catch (UniqueConstraintViolationException) {
            $conversation = Conversation::where('development_plan_id', $plan->id)->firstOrFail();
        }

        if (! $this->access->canView($user, $conversation)) {
            throw new AuthorizationException;
        }

        return $conversation;
    }
}
