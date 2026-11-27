<?php

namespace Tests\Feature\Competencies;

use App\Enums\WorkStatus;
use App\Livewire\Mentees\Trainings;
use App\Livewire\Trainings\Index;
use App\Models\LearningPath;
use App\Models\Mentorship;
use App\Models\Training;
use App\Models\TrainingAssignment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class TrainingAssignmentTest extends TestCase
{
    use RefreshDatabase;

    public function test_mentor_assigns_a_single_training(): void
    {
        $mentorship = Mentorship::factory()->create();
        $training = Training::factory()->create();

        Livewire::actingAs($mentorship->mentor)->test(Trainings::class, ['mentee' => $mentorship->mentee])
            ->call('openAssign')
            ->set('item', 'training:'.$training->id)
            ->set('due_on', now()->addWeek()->toDateString())
            ->call('assign')
            ->assertHasNoErrors();

        $assignment = TrainingAssignment::firstOrFail();
        $this->assertSame(WorkStatus::Assigned, $assignment->status);
        $this->assertSame($mentorship->mentor_id, $assignment->assigned_by);
    }

    public function test_assigning_a_path_is_idempotent_and_skips_archived_training(): void
    {
        $mentorship = Mentorship::factory()->create();
        [$a, $b] = Training::factory()->count(2)->create()->all();
        $archived = Training::factory()->archived()->create();
        $path = LearningPath::factory()->create();
        $path->trainings()->sync([$a->id => ['position' => 1], $b->id => ['position' => 2], $archived->id => ['position' => 3]]);
        TrainingAssignment::factory()->create(['training_id' => $a->id, 'mentee_id' => $mentorship->mentee_id]);

        $component = Livewire::actingAs($mentorship->mentor)->test(Trainings::class, ['mentee' => $mentorship->mentee])
            ->set('item', 'path:'.$path->id);

        $component->call('assign')->assertHasNoErrors();
        $component->call('assign')->assertHasNoErrors();

        $this->assertEqualsCanonicalizing(
            [$a->id, $b->id],
            TrainingAssignment::where('mentee_id', $mentorship->mentee_id)->pluck('training_id')->all(),
        );
        $this->assertSame($path->id, TrainingAssignment::where('training_id', $b->id)->value('learning_path_id'));
    }

    public function test_assignment_validation(): void
    {
        $mentorship = Mentorship::factory()->create();
        $archived = Training::factory()->archived()->create();

        Livewire::actingAs($mentorship->mentor)->test(Trainings::class, ['mentee' => $mentorship->mentee])
            ->call('assign')->assertHasErrors('item')
            ->set('item', 'training:'.$archived->id)->call('assign')->assertHasErrors('item')
            ->set('item', 'training:'.Training::factory()->create()->id)
            ->set('due_on', now()->subDay()->toDateString())
            ->call('assign')->assertHasErrors('due_on');

        $this->assertSame(0, TrainingAssignment::count());
    }

    public function test_only_the_active_mentor_assigns_training(): void
    {
        $mentorship = Mentorship::factory()->create();

        foreach ([$mentorship->mentee, User::factory()->admin()->create()] as $user) {
            Livewire::actingAs($user)->test(Trainings::class, ['mentee' => $mentorship->mentee])
                ->call('openAssign')
                ->assertForbidden();
        }

        Livewire::actingAs(User::factory()->mentor()->create())->test(Trainings::class, ['mentee' => $mentorship->mentee])
            ->assertForbidden();
    }

    public function test_mentee_starts_own_training_only(): void
    {
        $assignment = TrainingAssignment::factory()->create();
        $other = TrainingAssignment::factory()->create();

        Livewire::actingAs($assignment->mentee)->test(Index::class)
            ->assertSet('tab', 'mine')
            ->assertSee($assignment->training->title)
            ->assertDontSee($other->training->title)
            ->call('start', $assignment->id)
            ->assertHasNoErrors();

        $assignment->refresh();
        $this->assertSame(WorkStatus::InProgress, $assignment->status);
        $this->assertNotNull($assignment->started_at);

        Livewire::actingAs($assignment->mentee)->test(Index::class)
            ->call('start', $other->id)
            ->assertForbidden();

        Livewire::actingAs($assignment->mentee)->test(Index::class)
            ->call('start', $assignment->id)
            ->assertForbidden();
    }

    public function test_mentee_dashboard_lists_open_training(): void
    {
        $assignment = TrainingAssignment::factory()->create();

        $this->actingAs($assignment->mentee)->get(route('dashboard'))
            ->assertSee($assignment->training->title);
    }
}
