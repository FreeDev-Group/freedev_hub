<?php

namespace Tests\Feature\Mentorship\Advanced;

use App\Actions\Plans\AddPlanNote;
use App\Actions\Plans\ChangePlanStatus;
use App\Actions\Plans\SaveDevelopmentPlan;
use App\Actions\Plans\SavePlanItem;
use App\Enums\CompetencyLevel;
use App\Enums\GoalStatus;
use App\Enums\NotificationType;
use App\Enums\PlanStatus;
use App\Enums\WorkStatus;
use App\Livewire\Plans\Index;
use App\Livewire\Plans\Show;
use App\Models\AuditLog;
use App\Models\DevelopmentGoal;
use App\Models\DevelopmentPlan;
use App\Models\Skill;
use App\Models\SkillAssessment;
use App\Models\Training;
use App\Models\TrainingAssignment;
use App\Models\User;
use App\Services\Mentorship\AchievementEvaluator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

class DevelopmentPlanTest extends TestCase
{
    use MentorshipTestHelpers, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpMentorship();
    }

    private function plan(string $title = 'Backend foundations'): DevelopmentPlan
    {
        return app(SaveDevelopmentPlan::class)->handle($this->mentor, $this->mentee, null, [
            'title' => $title, 'short_term_objectives' => 'REST basics', 'target_on' => today()->addMonths(3)->toDateString(),
        ]);
    }

    private function progress(DevelopmentPlan $plan): array
    {
        return app(AchievementEvaluator::class)->progress($plan->items()->get(), $this->mentee->id);
    }

    private function expectValidation(callable $fn, string $key): void
    {
        try {
            $fn();
            $this->fail("Validation on {$key} expected");
        } catch (ValidationException $e) {
            $this->assertArrayHasKey($key, $e->errors());
        }
    }

    public function test_lifecycle_and_notifications(): void
    {
        $plan = $this->plan();
        $this->assertSame(PlanStatus::Draft, $plan->status);
        $this->assertFalse($this->mentee->can('view', $plan), 'drafts are hidden from the mentee');

        $this->expectValidation(fn () => app(ChangePlanStatus::class)->handle($this->mentor, $plan, PlanStatus::Active), 'status');

        $goal = DevelopmentGoal::factory()->create(['mentee_id' => $this->mentee->id]);
        app(SavePlanItem::class)->handle($this->mentor, $plan, ['item_type' => 'goal', 'item_id' => $goal->id]);
        app(ChangePlanStatus::class)->handle($this->mentor, $plan, PlanStatus::Active);

        $this->assertSame(PlanStatus::Active, $plan->fresh()->status);
        $this->assertTrue($this->mentee->can('view', $plan->fresh()));
        $this->assertContains(NotificationType::DevelopmentPlan->value, $this->kinds($this->mentee));

        app(ChangePlanStatus::class)->handle($this->mentor, $plan, PlanStatus::OnHold);
        app(ChangePlanStatus::class)->handle($this->mentor, $plan, PlanStatus::Active);
        $this->expectValidation(fn () => app(ChangePlanStatus::class)->handle($this->mentor, $plan, PlanStatus::Completed), 'note');
        app(ChangePlanStatus::class)->handle($this->mentor, $plan, PlanStatus::Completed, 'Objectives reached');
        $this->assertSame('Objectives reached', $plan->fresh()->closing_note);
        $this->expectValidation(fn () => app(ChangePlanStatus::class)->handle($this->mentor, $plan, PlanStatus::Active), 'status');
        app(ChangePlanStatus::class)->handle($this->mentor, $plan, PlanStatus::Archived);
        $this->assertFalse($this->mentor->can('update', $plan->fresh()));
        $this->assertSame(5, AuditLog::where('action', 'development_plan.status_changed')->count());
    }

    public function test_one_active_plan_per_mentee(): void
    {
        $goal = DevelopmentGoal::factory()->create(['mentee_id' => $this->mentee->id]);
        foreach ([$first = $this->plan('First'), $second = $this->plan('Second')] as $p) {
            app(SavePlanItem::class)->handle($this->mentor, $p, ['item_type' => 'goal', 'item_id' => $goal->id]);
        }
        app(ChangePlanStatus::class)->handle($this->mentor, $first, PlanStatus::Active);

        $this->expectValidation(fn () => app(ChangePlanStatus::class)->handle($this->mentor, $second, PlanStatus::Active), 'status');
    }

    public function test_items_reference_existing_records_without_duplicates(): void
    {
        $plan = $this->plan();
        $foreignGoal = DevelopmentGoal::factory()->create();
        $training = Training::factory()->create();

        $this->expectValidation(fn () => app(SavePlanItem::class)->handle($this->mentor, $plan, ['item_type' => 'goal', 'item_id' => $foreignGoal->id]), 'item_id');
        app(SavePlanItem::class)->handle($this->mentor, $plan, ['item_type' => 'training', 'item_id' => $training->id]);
        $this->expectValidation(fn () => app(SavePlanItem::class)->handle($this->mentor, $plan, ['item_type' => 'training', 'item_id' => $training->id]), 'item_id');
        $this->expectValidation(fn () => app(SavePlanItem::class)->handle($this->mentor, $plan, ['item_type' => 'skill', 'item_id' => Skill::factory()->create()->id]), 'target_level');

        $this->assertSame(1, $plan->items()->count());
        $this->assertSame(1, Training::count(), 'no copy of the training is created');
    }

    public function test_progress_counts_only_validated_achievements_and_mentor_assessments(): void
    {
        $plan = $this->plan();
        $goal = DevelopmentGoal::factory()->create(['mentee_id' => $this->mentee->id]);
        $training = Training::factory()->create();
        $skill = Skill::factory()->create();
        $assignment = TrainingAssignment::factory()->create(['mentee_id' => $this->mentee->id, 'training_id' => $training->id, 'status' => WorkStatus::PendingReview]);
        foreach ([['goal', $goal->id], ['training', $training->id]] as [$type, $id]) {
            app(SavePlanItem::class)->handle($this->mentor, $plan, ['item_type' => $type, 'item_id' => $id]);
        }
        app(SavePlanItem::class)->handle($this->mentor, $plan, ['item_type' => 'skill', 'item_id' => $skill->id, 'target_level' => CompetencyLevel::Autonomous->value]);

        $this->assertSame(0, $this->progress($plan)['done'], 'submitted work is not progress yet');

        $goal->update(['status' => GoalStatus::Achieved]);
        $assignment->update(['status' => WorkStatus::Validated]);
        SkillAssessment::factory()->create(['mentee_id' => $this->mentee->id, 'skill_id' => $skill->id, 'assessor_id' => $this->mentor->id, 'level' => CompetencyLevel::Assisted]);

        $progress = $this->progress($plan);
        $this->assertSame(2, $progress['done'], 'the skill is below its target level');
        $this->assertSame(3, $progress['total']);
        $this->assertSame(67, $progress['percent']);
    }

    public function test_mentee_feedback_and_mentor_recommendations(): void
    {
        $plan = $this->plan();
        $this->assertFalse($this->mentee->can('comment', $plan));

        $goal = DevelopmentGoal::factory()->create(['mentee_id' => $this->mentee->id]);
        app(SavePlanItem::class)->handle($this->mentor, $plan, ['item_type' => 'goal', 'item_id' => $goal->id]);
        app(ChangePlanStatus::class)->handle($this->mentor, $plan, PlanStatus::Active);

        $note = app(AddPlanNote::class)->handle($this->mentee, $plan->fresh(), 'I would like more frontend work');
        $this->assertSame('feedback', $note->kind);
        $this->assertContains(NotificationType::DevelopmentPlan->value, $this->kinds($this->mentor));
        $this->assertSame('recommendation', app(AddPlanNote::class)->handle($this->mentor, $plan->fresh(), 'Try Livewire')->kind);
        $this->assertFalse($this->mentee->can('update', $plan->fresh()));
    }

    public function test_authorization_and_reassignment(): void
    {
        $plan = $this->plan();
        $newMentor = User::factory()->mentor()->create();
        $otherMentee = User::factory()->mentee()->create();

        $this->assertFalse($this->mentor->can('create', [DevelopmentPlan::class, $otherMentee]));
        $this->assertFalse($this->mentee->can('create', [DevelopmentPlan::class, $this->mentee]));
        $this->assertTrue($this->admin->can('view', $plan));
        $this->assertFalse($this->admin->can('update', $plan), 'administrators monitor, mentors manage');
        $this->assertFalse($otherMentee->can('view', $plan));

        $this->reassign($this->mentee, $newMentor);
        $plan = $plan->fresh();
        $this->assertFalse($this->mentor->can('view', $plan));
        $this->assertFalse($this->mentor->can('update', $plan));
        $this->assertTrue($newMentor->can('update', $plan));
        $this->actingAs($this->mentor)->get(route('plans.show', $plan))->assertForbidden();
        $this->actingAs($newMentor)->get(route('plans.show', $plan))->assertOk()->assertSee('Backend foundations');
    }

    public function test_adding_training_can_assign_it_through_the_existing_workflow(): void
    {
        $plan = $this->plan();
        $training = Training::factory()->create();

        Livewire::actingAs($this->mentor)->test(Show::class, ['plan' => $plan])
            ->set('itemType', 'training')->set('itemId', (string) $training->id)->set('assignNow', true)
            ->call('saveItem')->assertHasNoErrors();

        $this->assertSame(1, $plan->items()->count());
        $this->assertSame(1, TrainingAssignment::where('mentee_id', $this->mentee->id)->where('training_id', $training->id)->count());

        Livewire::actingAs($this->mentee)->test(Show::class, ['plan' => $plan])->assertForbidden();
    }

    public function test_index_scoping_and_pages_render(): void
    {
        $plan = $this->plan('Visible plan');
        $other = User::factory()->mentee()->create();
        $this->pair(User::factory()->mentor()->create(), $other);
        DevelopmentPlan::create(['mentee_id' => $other->id, 'created_by' => $this->admin->id, 'title' => 'Hidden plan', 'status' => PlanStatus::Active]);

        Livewire::actingAs($this->mentor)->test(Index::class)->assertSee('Visible plan')->assertDontSee('Hidden plan');
        Livewire::actingAs($this->admin)->test(Index::class)->assertSee('Visible plan')->assertSee('Hidden plan');
        Livewire::actingAs($this->mentee)->test(Index::class)->assertDontSee('Visible plan')->assertDontSee('Hidden plan');
        $this->actingAs($this->mentor)->get(route('plans.show', $plan))->assertOk();
        $this->actingAs($this->mentor)->get(route('mentees.show', ['mentee' => $this->mentee, 'tab' => 'plans']))->assertOk()->assertSee('Visible plan');
    }
}
