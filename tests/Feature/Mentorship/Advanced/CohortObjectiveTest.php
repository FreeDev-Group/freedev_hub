<?php

namespace Tests\Feature\Mentorship\Advanced;

use App\Actions\CohortObjectives\ChangeObjectiveStatus;
use App\Actions\CohortObjectives\SaveCohortObjective;
use App\Enums\NotificationType;
use App\Enums\ObjectiveStatus;
use App\Enums\WorkStatus;
use App\Livewire\CohortObjectives\Index;
use App\Models\Cohort;
use App\Models\CohortObjective;
use App\Models\Training;
use App\Models\TrainingAssignment;
use App\Models\User;
use App\Services\Mentorship\CohortProgress;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

class CohortObjectiveTest extends TestCase
{
    use MentorshipTestHelpers, RefreshDatabase;

    private Cohort $cohort;

    private Training $training;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpMentorship();
        $this->cohort = Cohort::factory()->create(['name' => 'Alpha 2026']);
        $this->mentee->update(['cohort_id' => $this->cohort->id]);
        $this->training = Training::factory()->create();
    }

    private function objective(array $overrides = [], ?Cohort $cohort = null): CohortObjective
    {
        return app(SaveCohortObjective::class)->handle($this->admin, null, $overrides + [
            'cohort_id' => ($cohort ?? $this->cohort)->id, 'title' => 'Everyone ships an API', 'due_on' => today()->addMonth()->toDateString(),
            'mentor_ids' => [$this->mentor->id], 'items' => [['item_type' => 'training', 'item_id' => $this->training->id]],
        ]);
    }

    public function test_admin_defines_objective_and_responsible_mentors_are_notified(): void
    {
        $objective = $this->objective();

        $this->assertSame(ObjectiveStatus::Active, $objective->status);
        $this->assertSame([$this->mentor->id], $objective->mentors()->pluck('users.id')->all());
        $this->assertContains(NotificationType::CohortObjective->value, $this->kinds($this->mentor));

        app(SaveCohortObjective::class)->handle($this->admin, $objective, ['cohort_id' => $this->cohort->id, 'title' => 'Renamed', 'mentor_ids' => [$this->mentor->id],
            'items' => [['item_type' => 'training', 'item_id' => $this->training->id]]]);
        $this->assertSame(1, $this->mentor->notifications()->where('data->kind', NotificationType::CohortObjective->value)->count(), 'unchanged mentors are not re-notified');
    }

    public function test_validation_of_targets_and_mentors(): void
    {
        foreach ([
            ['items' => []],
            ['items' => [['item_type' => 'goal', 'item_id' => 1]]], // individual goals are not cohort targets
            ['items' => [['item_type' => 'training', 'item_id' => 99999]]],
            ['mentor_ids' => [$this->mentee->id]],
        ] as $i => $case) {
            try {
                $this->objective($case);
                $this->fail("Case {$i} accepted");
            } catch (ValidationException) {
                $this->addToAssertionCount(1);
            }
        }
        $this->assertSame(0, CohortObjective::count());
    }

    public function test_progress_is_the_share_of_mentees_with_validated_work(): void
    {
        $objective = $this->objective();
        $second = User::factory()->mentee()->create(['cohort_id' => $this->cohort->id]);
        TrainingAssignment::factory()->create(['mentee_id' => $this->mentee->id, 'training_id' => $this->training->id, 'status' => WorkStatus::Validated]);
        TrainingAssignment::factory()->create(['mentee_id' => $second->id, 'training_id' => $this->training->id, 'status' => WorkStatus::PendingReview]);

        $progress = app(CohortProgress::class)->forObjectives(collect([$objective->load('items')]))[$objective->id];
        $this->assertSame(2, $progress['mentees']);
        $this->assertSame(50, $progress['percent']);

        $comparison = app(CohortProgress::class)->comparison();
        $this->assertSame('Alpha 2026', $comparison->first()['cohort']->name);
        $this->assertSame(50, $comparison->first()['percent']);
    }

    public function test_empty_cohort_shows_no_progress_rather_than_zero(): void
    {
        $empty = Cohort::factory()->create();
        $objective = $this->objective(cohort: $empty);

        $this->assertNull(app(CohortProgress::class)->forObjectives(collect([$objective->load('items')]))[$objective->id]['percent']);
    }

    public function test_mentor_access_is_limited_to_authorized_cohorts(): void
    {
        $objective = $this->objective(['mentor_ids' => []]);
        $foreign = $this->objective(['mentor_ids' => [], 'title' => 'Foreign objective'], Cohort::factory()->create());
        $stranger = User::factory()->mentor()->create();

        $this->assertTrue($this->mentor->can('view', $objective), 'cohort of an active mentee');
        $this->assertFalse($this->mentor->can('view', $foreign));
        $this->assertFalse($stranger->can('view', $objective));
        $this->assertFalse($this->mentor->can('update', $objective));
        $this->assertFalse($this->mentor->can('achieve', $objective), 'only responsible mentors');
        $this->assertFalse($this->mentee->can('viewAny', CohortObjective::class));

        Livewire::actingAs($this->mentor)->test(Index::class)->assertSee('Everyone ships an API')->assertDontSee('Foreign objective');
        $this->actingAs($this->mentor)->get(route('cohort-objectives.show', $foreign))->assertForbidden();
        $this->actingAs($this->mentee)->get(route('cohort-objectives.index'))->assertForbidden();

        // Reassignment to a mentor outside the cohort removes access.
        $this->reassign($this->mentee, User::factory()->mentor()->create());
        $this->assertFalse($this->mentor->can('view', $objective->fresh()));
    }

    public function test_responsible_mentor_marks_objective_achieved(): void
    {
        $objective = $this->objective();
        $this->assertTrue($this->mentor->can('achieve', $objective));

        app(ChangeObjectiveStatus::class)->handle($this->mentor, $objective, ObjectiveStatus::Achieved);
        $this->assertSame(ObjectiveStatus::Achieved, $objective->fresh()->status);
        $this->assertContains(NotificationType::CohortObjective->value, $this->kinds($this->admin));
        $this->actingAs($this->admin)->get(route('cohort-objectives.show', $objective))->assertOk()->assertSee('Everyone ships an API');
        $this->actingAs($this->admin)->get(route('cohort-objectives.index'))->assertOk()->assertSee('Alpha 2026');
    }
}
