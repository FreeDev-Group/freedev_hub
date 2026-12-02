<?php

namespace App\Services;

use App\Enums\NotificationType;
use App\Enums\ProjectRole;
use App\Enums\ReviewDecision;
use App\Mail\Design\TransactionalEmails;
use App\Models\Contracts\Reviewable;
use App\Models\ProjectEvaluation;
use App\Models\Review;
use App\Models\Submission;
use App\Models\Task;
use App\Models\TrainingAssignment;
use App\Models\User;
use App\Notifications\WorkflowNotification;
use Closure;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Support\Traits\Localizable;

/**
 * Sends workflow notifications once the surrounding transaction commits.
 * Messages are built in each recipient's language; the acting user and
 * deactivated accounts are never notified.
 */
class Notifier
{
    use Localizable;

    /**
     * @param  iterable<User>|User  $recipients
     * @param  Closure(User): array  $message  returns [title, body] or [title, body, email details, email status]
     */
    public function send(iterable|User $recipients, NotificationType $kind, Closure $message, string $url, ?string $subject = null, ?User $actor = null): void
    {
        $recipients = Collection::wrap($recipients instanceof User ? [$recipients] : $recipients)
            ->filter(fn (User $u) => $u->is_active && $u->id !== $actor?->id)
            ->unique('id');

        DB::afterCommit(function () use ($recipients, $kind, $message, $url, $subject) {
            foreach ($recipients as $user) {
                $built = $this->withLocale($user->locale ?: config('app.locale'), fn () => $message($user));
                $user->notify(new WorkflowNotification($kind, $built[0], $built[1], $url, $subject, $built[2] ?? [], $built[3] ?? null));
            }
        });
    }

    /**
     * @param  Collection<int, User>|list<User>  $assignees
     */
    public function taskAssigned(Task $task, iterable $assignees, User $actor): void
    {
        $this->send($assignees, NotificationType::TaskAssigned,
            fn () => [
                __('New task: :title', ['title' => $task->title]),
                __('You were assigned to ":title" in :project.', ['title' => $task->title, 'project' => $task->project->name]),
                [__('Task') => $task->title, __('Project') => $task->project->name, __('Priority') => $task->priority?->label(), __('Due date') => TransactionalEmails::date($task->due_on), __('Assigned by') => $actor->name],
            ],
            route('projects.show', ['project' => $task->project_id, 'task' => $task->id]), "task:{$task->id}", $actor);
    }

    /**
     * @param  Collection<int, TrainingAssignment>  $assignments
     */
    public function trainingAssigned(User $mentee, Collection $assignments, User $actor): void
    {
        if ($assignments->isEmpty()) {
            return;
        }

        $first = $assignments->first()->loadMissing('training');

        $this->send($mentee, NotificationType::TrainingAssigned,
            fn () => [
                __('New training assigned'),
                $assignments->count() === 1
                    ? __(':mentor assigned you ":title".', ['mentor' => $actor->name, 'title' => $first->training->title])
                    : __(':mentor assigned you :count trainings.', ['mentor' => $actor->name, 'count' => $assignments->count()]),
                $assignments->count() === 1
                    ? [__('Training') => $first->training->title, __('Due date') => TransactionalEmails::date($first->due_on), __('Assigned by') => $actor->name]
                    : [__('Trainings') => (string) $assignments->count(), __('Assigned by') => $actor->name],
            ],
            route('trainings.index', ['tab' => 'mine']), "training_assignment:{$first->id}", $actor);
    }

    public function workSubmitted(Submission $submission, Reviewable $work, User $submitter): void
    {
        $this->send($this->reviewersFor($work), NotificationType::WorkSubmitted,
            fn () => [
                __('Review requested: :title', ['title' => $work->reviewTitle()]),
                __(':name submitted work for review (:context).', ['name' => $submitter->name, 'context' => $work->reviewContext()]),
                [__('Work') => $work->reviewTitle(), __('Context') => $work->reviewContext(), __('Submitted by') => $submitter->name],
                ['label' => __('Pending review'), 'tone' => 'info'],
            ],
            route('reviews.show', $submission), "submission:{$submission->id}", $submitter);
    }

    public function submissionReviewed(Submission $submission, Review $review, User $reviewer): void
    {
        $work = $submission->submittable;
        $approved = $review->decision === ReviewDecision::Approved;

        $this->send($submission->submitter, NotificationType::SubmissionReviewed,
            fn () => [
                $approved ? __('Validated: :title', ['title' => $work->reviewTitle()]) : __('Changes requested: :title', ['title' => $work->reviewTitle()]),
                $approved ? __(':name validated your work.', ['name' => $reviewer->name]) : __(':name asked for changes to your work.', ['name' => $reviewer->name]),
                [__('Work') => $work->reviewTitle(), __('Reviewer') => $reviewer->name, __('Feedback') => Str::limit((string) $review->feedback, 600)],
                $approved ? ['label' => __('Validated'), 'tone' => 'success'] : ['label' => __('Changes requested'), 'tone' => 'warning'],
            ],
            $work->workspaceUrl(), "submission:{$submission->id}", $reviewer);
    }

    public function evaluationPublished(ProjectEvaluation $evaluation, User $actor): void
    {
        $this->send($evaluation->mentee, NotificationType::EvaluationPublished,
            fn () => [
                __('Evaluation published: :project', ['project' => $evaluation->project->name]),
                __('Your evaluation for :project is available.', ['project' => $evaluation->project->name]),
                [__('Project') => $evaluation->project->name],
                ['label' => __('Published'), 'tone' => 'success'],
            ],
            route('evaluations.show', $evaluation), "evaluation:{$evaluation->id}", $actor);
    }

    /**
     * @return Collection<int, User>
     */
    protected function reviewersFor(Reviewable $work): Collection
    {
        return match (true) {
            $work instanceof Task => $work->project->members()->wherePivot('role', ProjectRole::Lead->value)->get()
                ->filter(fn (User $u) => $work->canBeReviewedBy($u))->values(),
            $work instanceof TrainingAssignment => collect([$work->mentee->activeMentorship()->with('mentor')->first()?->mentor])
                ->filter()->filter(fn (User $u) => $work->canBeReviewedBy($u))->values(),
            default => collect(),
        };
    }
}
