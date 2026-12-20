<?php

namespace App\Services\Mentorship;

use App\Enums\CompetencyLevel;
use App\Models\InitialAssessment;
use App\Models\InitialAssessmentScore;
use App\Models\SkillAssessment;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Compares an initial assessment with what was assessed afterwards: the latest competency
 * assessment for skill rows, the latest later published initial assessment for other criteria.
 */
class AssessmentComparison
{
    /**
     * @return Collection<int, array{score: InitialAssessmentScore, current: ?CompetencyLevel, current_at: ?CarbonInterface, delta: ?int}>
     */
    public function rows(InitialAssessment $assessment): Collection
    {
        $scores = $assessment->scores()->with('skill:id,name')->get();
        $since = $assessment->published_at ?? now();

        $latestSkill = SkillAssessment::whereIn('id', SkillAssessment::selectRaw('max(id)')
            ->where('mentee_id', $assessment->mentee_id)
            ->whereIn('skill_id', $scores->pluck('skill_id')->filter())
            ->where(fn ($q) => $q->whereNull('initial_assessment_id')->orWhere('initial_assessment_id', '!=', $assessment->id))
            ->where('assessed_at', '>=', $since)
            ->groupBy('skill_id'))->get()->keyBy('skill_id');

        $later = InitialAssessmentScore::query()
            ->join('initial_assessments', 'initial_assessments.id', '=', 'initial_assessment_scores.initial_assessment_id')
            ->where('initial_assessments.mentee_id', $assessment->mentee_id)
            ->where('initial_assessments.status', 'published')
            ->where('initial_assessments.id', '!=', $assessment->id)
            ->where('initial_assessments.published_at', '>', $since)
            ->whereIn('initial_assessment_scores.assessment_criterion_id', $scores->pluck('assessment_criterion_id')->filter())
            ->orderBy('initial_assessments.published_at')
            ->get(['initial_assessment_scores.*', 'initial_assessments.published_at as compared_at'])
            ->keyBy('assessment_criterion_id');

        return $scores->map(function (InitialAssessmentScore $score) use ($latestSkill, $later) {
            $current = $score->skill_id ? $latestSkill->get($score->skill_id) : $later->get($score->assessment_criterion_id);
            $level = $current?->level;

            return [
                'score' => $score,
                'current' => $level,
                'current_at' => $current instanceof SkillAssessment ? $current->assessed_at : ($current ? Carbon::parse($current->compared_at) : null),
                'delta' => $level && $score->level ? $level->value - $score->level->value : null,
            ];
        });
    }
}
