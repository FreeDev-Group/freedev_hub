<?php

namespace Tests\Feature\Competencies;

use App\Livewire\Trainings\Index;
use App\Livewire\Trainings\Paths;
use App\Models\LearningPath;
use App\Models\Skill;
use App\Models\Training;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class TrainingCatalogTest extends TestCase
{
    use RefreshDatabase;

    public function test_catalog_is_visible_to_all_roles_but_not_to_users_without_role(): void
    {
        foreach ([User::factory()->admin()->create(), User::factory()->mentor()->create(), User::factory()->mentee()->create()] as $user) {
            $this->actingAs($user)->get(route('trainings.index'))->assertOk();
        }

        $this->actingAs(User::factory()->create())->get(route('trainings.index'))->assertForbidden();
    }

    public function test_mentors_and_admins_manage_catalog_mentees_do_not(): void
    {
        $this->actingAs(User::factory()->mentor()->create())->get(route('trainings.paths'))->assertOk();
        $this->actingAs(User::factory()->mentee()->create())->get(route('trainings.paths'))->assertForbidden();

        Livewire::actingAs(User::factory()->mentee()->create())->test(Index::class)
            ->call('edit')->assertForbidden();
    }

    public function test_mentor_creates_training_linked_to_skills(): void
    {
        $mentor = User::factory()->mentor()->create();
        $skills = Skill::factory()->count(2)->create();

        Livewire::actingAs($mentor)->test(Index::class)
            ->call('edit')
            ->set('title', 'Testing Laravel applications')
            ->set('trainingType', 'external')
            ->set('resource_url', 'https://laravel.com/docs/testing')
            ->set('estimated_hours', '6')
            ->set('skill_ids', $skills->pluck('id')->map(fn ($id) => (string) $id)->all())
            ->call('save')
            ->assertHasNoErrors();

        $training = Training::firstOrFail();
        $this->assertSame($mentor->id, $training->created_by);
        $this->assertEqualsCanonicalizing($skills->pluck('id')->all(), $training->skills->pluck('id')->all());
    }

    public function test_external_training_requires_a_valid_url(): void
    {
        Livewire::actingAs(User::factory()->admin()->create())->test(Index::class)
            ->call('edit')
            ->set('title', 'Course')
            ->set('trainingType', 'external')
            ->call('save')
            ->assertHasErrors('resource_url')
            ->set('resource_url', 'javascript:alert(1)')
            ->call('save')
            ->assertHasErrors('resource_url');
    }

    public function test_catalog_filters_and_hides_archived_training(): void
    {
        $skill = Skill::factory()->create();
        Training::factory()->create(['title' => 'Linked course'])->skills()->attach($skill);
        Training::factory()->create(['title' => 'Other course']);
        Training::factory()->archived()->create(['title' => 'Old course']);

        Livewire::actingAs(User::factory()->mentor()->create())->test(Index::class)
            ->assertSee('Linked course')->assertSee('Other course')->assertDontSee('Old course')
            ->set('skill', (string) $skill->id)
            ->assertSee('Linked course')->assertDontSee('Other course');
    }

    public function test_learning_path_keeps_training_order(): void
    {
        [$a, $b, $c] = Training::factory()->count(3)->create()->all();

        Livewire::actingAs(User::factory()->admin()->create())->test(Paths::class)
            ->call('edit')
            ->set('name', 'Laravel fundamentals')
            ->set('addTrainingId', (string) $a->id)->call('addStep')
            ->set('addTrainingId', (string) $b->id)->call('addStep')
            ->set('addTrainingId', (string) $c->id)->call('addStep')
            ->call('moveStep', 2, -1)
            ->call('save')
            ->assertHasNoErrors();

        $path = LearningPath::firstOrFail();
        $this->assertSame([$a->id, $c->id, $b->id], $path->trainings->pluck('id')->all());
    }

    public function test_learning_path_requires_training(): void
    {
        Livewire::actingAs(User::factory()->admin()->create())->test(Paths::class)
            ->call('edit')
            ->set('name', 'Empty path')
            ->call('save')
            ->assertHasErrors('training_ids');
    }
}
