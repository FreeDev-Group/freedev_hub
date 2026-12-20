<?php

namespace Tests\Feature\Mentorship\Advanced;

use App\Actions\Assessments\PublishInitialAssessment;
use App\Actions\Assessments\SaveAssessmentCriterion;
use App\Actions\Assessments\SaveInitialAssessment;
use App\Actions\Assessments\StartInitialAssessment;
use App\Enums\CompetencyLevel;
use App\Enums\NotificationType;
use App\Models\AssessmentCriterion;
use App\Models\InitialAssessment;
use App\Models\Skill;
use App\Models\SkillAssessment;
use App\Models\User;
use App\Services\Mentorship\AssessmentComparison;
use Database\Seeders\MentorshipReferenceSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class InitialAssessmentTest extends TestCase
{
    use MentorshipTestHelpers, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpMentorship();
    }

    private function filled(InitialAssessment $assessment, array $skills = [], int $level = 2): InitialAssessment
    {
        app(SaveInitialAssessment::class)->handle($this->mentor, $assessment, [
            'assessed_on' => today()->toDateString(), 'summary' => 'Solid start', 'recommendations' => 'Practice testing',
            'learning_objectives' => 'Ship a Laravel API', 'skill_ids' => array_map(fn ($s) => $s->id, $skills),
        ]);
        $scores = $assessment->scores()->get()->mapWithKeys(fn ($s) => [$s->id => ['level' => $level, 'comment' => null]])->all();

        return app(SaveInitialAssessment::class)->handle($this->mentor, $assessment->fresh(), [
            'assessed_on' => today()->toDateString(), 'summary' => 'Solid start', 'recommendations' => 'Practice testing',
            'learning_objectives' => 'Ship a Laravel API', 'scores' => $scores,
        ]);
    }

    public function test_draft_uses_configured_criteria_with_name_snapshots(): void
    {
        $assessment = app(StartInitialAssessment::class)->handle($this->mentor, $this->mentee);

        $this->assertSame(array_column(MentorshipReferenceSeeder::CRITERIA, 0), $assessment->scores()->pluck('criterion_name')->all());
        $this->assertTrue($assessment->is(app(StartInitialAssessment::class)->handle($this->mentor, $this->mentee)), 'one draft at a time');

        AssessmentCriterion::where('name', 'Teamwork')->update(['name' => 'Collaboration']);
        $this->assertContains('Teamwork', $assessment->scores()->pluck('criterion_name')->all(), 'history keeps the original name');
    }

    public function test_publish_requires_complete_scores_and_writes_skill_history(): void
    {
        $skill = Skill::factory()->create();
        $assessment = app(StartInitialAssessment::class)->handle($this->mentor, $this->mentee);

        try {
            app(PublishInitialAssessment::class)->handle($this->mentor, $assessment);
            $this->fail('Incomplete assessment published');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('scores', $e->errors());
        }

        $assessment = $this->filled($assessment, [$skill]);
        app(PublishInitialAssessment::class)->handle($this->mentor, $assessment);

        $this->assertTrue($assessment->fresh()->isPublished());
        $this->assertDatabaseHas('skill_assessments', ['mentee_id' => $this->mentee->id, 'skill_id' => $skill->id, 'level' => 2, 'initial_assessment_id' => $assessment->id]);
        $this->assertContains(NotificationType::InitialAssessmentPublished->value, $this->kinds($this->mentee));
        $this->assertFalse($this->mentor->can('update', $assessment->fresh()), 'published assessments are final');
        $this->assertDatabaseHas('audit_logs', ['action' => 'initial_assessment.published']);
    }

    public function test_comparison_with_later_competency_assessments(): void
    {
        $skill = Skill::factory()->create();
        $assessment = $this->filled(app(StartInitialAssessment::class)->handle($this->mentor, $this->mentee), [$skill]);
        app(PublishInitialAssessment::class)->handle($this->mentor, $assessment);

        $this->travel(1)->day();
        SkillAssessment::factory()->create(['mentee_id' => $this->mentee->id, 'skill_id' => $skill->id, 'assessor_id' => $this->mentor->id, 'level' => CompetencyLevel::Advanced, 'assessed_at' => now()]);

        $row = app(AssessmentComparison::class)->rows($assessment->fresh())->first(fn ($r) => $r['score']->skill_id === $skill->id);
        $this->assertSame(CompetencyLevel::Advanced, $row['current']);
        $this->assertSame(2, $row['delta']);
    }

    public function test_mentees_cannot_assess_themselves_or_see_drafts(): void
    {
        $assessment = app(StartInitialAssessment::class)->handle($this->mentor, $this->mentee);

        $this->assertFalse($this->mentee->can('create', [InitialAssessment::class, $this->mentee]));
        $this->assertFalse($this->mentee->can('view', $assessment));
        $this->assertFalse($this->mentee->can('publish', $assessment));
        $this->actingAs($this->mentee)->get(route('assessments.show', $assessment))->assertForbidden();

        $this->expectException(ValidationException::class);
        app(PublishInitialAssessment::class)->handle($this->mentee, $this->filled($assessment));
    }

    public function test_former_mentor_loses_access(): void
    {
        $assessment = app(StartInitialAssessment::class)->handle($this->mentor, $this->mentee);
        $newMentor = User::factory()->mentor()->create();
        $this->reassign($this->mentee, $newMentor);

        $this->assertFalse($this->mentor->can('update', $assessment->fresh()));
        $this->assertFalse($this->mentor->can('view', $assessment->fresh()));
        $this->assertTrue($newMentor->can('update', $assessment->fresh()));
        $this->actingAs($this->mentor)->get(route('assessments.show', $assessment))->assertForbidden();
        $this->actingAs($newMentor)->get(route('assessments.show', $assessment))->assertOk();
    }

    public function test_published_assessment_page_renders_for_mentee(): void
    {
        $assessment = $this->filled(app(StartInitialAssessment::class)->handle($this->mentor, $this->mentee));
        app(PublishInitialAssessment::class)->handle($this->mentor, $assessment);

        $this->actingAs($this->mentee)->get(route('assessments.show', $assessment))->assertOk()->assertSee('Practice testing');
    }

    public function test_criteria_are_configurable_by_administrators_only(): void
    {
        $criterion = app(SaveAssessmentCriterion::class)->handle($this->admin, null, ['name' => 'Code review', 'description' => 'Reviews peers']);
        $this->assertDatabaseHas('assessment_criteria', ['id' => $criterion->id, 'name' => 'Code review']);
        $this->assertContains('Code review', app(StartInitialAssessment::class)->handle($this->mentor, $this->mentee)->scores()->pluck('criterion_name'));

        $this->actingAs($this->mentor)->get(route('admin.mentorship-settings'))->assertForbidden();
        $this->actingAs($this->admin)->get(route('admin.mentorship-settings'))->assertOk()->assertSee('Code review');
    }
}
