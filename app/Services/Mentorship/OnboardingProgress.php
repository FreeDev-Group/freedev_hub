<?php

namespace App\Services\Mentorship;

use App\Enums\OnboardingCheck;
use App\Enums\OnboardingStepMode;
use App\Models\DevelopmentGoal;
use App\Models\GitHubAccount;
use App\Models\InitialAssessment;
use App\Models\MenteeOnboarding;
use App\Models\OnboardingStep;
use App\Models\OnboardingStepCompletion;
use App\Models\TrainingAssignment;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

/**
 * Onboarding checklist state. A step is done when a completion was recorded, or — for automatic
 * steps — when the platform record it checks exists. The final mentor approval is always required
 * and completes the onboarding; it never validates competencies.
 */
class OnboardingProgress
{
    /** @var ?Collection<int, OnboardingStep> */
    protected ?Collection $steps = null;

    public function ensure(User $mentee): MenteeOnboarding
    {
        $existing = $mentee->relationLoaded('onboarding') ? $mentee->onboarding : MenteeOnboarding::where('mentee_id', $mentee->id)->first();

        return $existing ?? tap(MenteeOnboarding::firstOrCreate(['mentee_id' => $mentee->id], [
            'started_at' => $start = $mentee->activated_at ?? now(),
            'due_on' => $start->copy()->addDays((int) config('mentorship.onboarding.expected_days'))->toDateString(),
        ]), fn ($o) => $mentee->setRelation('onboarding', $o));
    }

    /** @return Collection<int, OnboardingStep> */
    public function steps(): Collection
    {
        return $this->steps ??= OnboardingStep::available()->ordered()->get();
    }

    public function flush(): void
    {
        $this->steps = null;
    }

    /**
     * @return array{onboarding: MenteeOnboarding, rows: list<array{step: OnboardingStep, applicable: bool, done: bool, completed_at: ?CarbonInterface, completer: ?User}>, done: int, total: int, percent: int, ready: bool, completed: bool}
     */
    public function checklist(User $mentee): array
    {
        $onboarding = $this->ensure($mentee)->load(['completions.completer', 'approver']);

        return $this->summarize($onboarding, $this->liveChecks(collect([$mentee->id]))) + ['onboarding' => $onboarding];
    }

    /**
     * Summaries for many mentees with a fixed number of queries.
     *
     * @param  Collection<int, User>  $mentees  with `onboarding` loaded (missing rows are created)
     * @return Collection<int, array{onboarding: MenteeOnboarding, done: int, total: int, percent: int, ready: bool, completed: bool}>
     */
    public function summaries(Collection $mentees): Collection
    {
        $onboardings = $mentees->mapWithKeys(fn (User $m) => [$m->id => $this->ensure($m)]);
        $completions = OnboardingStepCompletion::whereIn('mentee_onboarding_id', $onboardings->pluck('id'))->get()->groupBy('mentee_onboarding_id');
        $live = $this->liveChecks($mentees->pluck('id'));

        return $onboardings->map(function (MenteeOnboarding $o) use ($completions, $live) {
            $o->setRelation('completions', $completions->get($o->id, collect()));

            return $this->summarize($o, $live) + ['onboarding' => $o];
        });
    }

    /**
     * @param  array<string, array<int, true>>  $live
     */
    protected function summarize(MenteeOnboarding $onboarding, array $live): array
    {
        $recorded = $onboarding->completions->keyBy('onboarding_step_id');
        $rows = [];

        foreach ($this->steps() as $step) {
            $completion = $recorded->get($step->id);
            $liveDone = $step->mode === OnboardingStepMode::Automatic && $step->check_key
                && isset($live[$step->check_key->value][$onboarding->mentee_id]);
            $rows[] = [
                'step' => $step,
                'applicable' => $step->appliesTo($onboarding),
                'done' => $completion !== null || $liveDone,
                'recorded' => $completion !== null,
                'completed_at' => $completion?->completed_at,
                'completer' => $completion?->relationLoaded('completer') ? $completion->completer : null,
            ];
        }

        $required = array_values(array_filter($rows, fn ($r) => $r['applicable'] && $r['step']->is_required));
        $requiredDone = count(array_filter($required, fn ($r) => $r['done']));
        $completed = $onboarding->isCompleted();
        // The mentor approval counts as the last required step.
        $total = count($required) + 1;
        $done = $requiredDone + ($completed ? 1 : 0);

        return [
            'rows' => $rows,
            'done' => $done,
            'total' => $total,
            'percent' => (int) round($done * 100 / $total),
            'ready' => ! $completed && $requiredDone === count($required),
            'completed' => $completed,
        ];
    }

    /**
     * Mentees for which each automatic check currently holds.
     *
     * @param  Collection<int, int>  $ids
     * @return array<string, array<int, true>>
     */
    public function liveChecks(Collection $ids): array
    {
        $flip = fn (Collection $c) => $c->unique()->mapWithKeys(fn ($id) => [$id => true])->all();
        $checks = $this->steps()->pluck('check_key')->filter()->map(fn (OnboardingCheck $c) => $c->value)->all();
        $live = [];

        foreach ($checks as $check) {
            $live[$check] = $flip(match (OnboardingCheck::from($check)) {
                OnboardingCheck::AccountActivated => User::whereIn('id', $ids)->whereNotNull('activated_at')->pluck('id'),
                OnboardingCheck::ProfileCompleted => User::whereIn('id', $ids)->whereNotNull('timezone')->whereNotNull('locale')->where('name', '!=', '')->pluck('id'),
                OnboardingCheck::GitHubConnected => GitHubAccount::whereIn('user_id', $ids)->pluck('user_id'),
                OnboardingCheck::InitialAssessment => InitialAssessment::published()->whereIn('mentee_id', $ids)->pluck('mentee_id'),
                OnboardingCheck::DevelopmentGoals => DevelopmentGoal::whereIn('mentee_id', $ids)->pluck('mentee_id'),
                OnboardingCheck::LearningPath => TrainingAssignment::whereIn('mentee_id', $ids)->pluck('mentee_id'),
            });
        }

        return $live;
    }
}
