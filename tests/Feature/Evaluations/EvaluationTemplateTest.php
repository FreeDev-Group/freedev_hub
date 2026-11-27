<?php

namespace Tests\Feature\Evaluations;

use App\Livewire\Admin\EvaluationTemplates\Index;
use App\Models\EvaluationTemplate;
use App\Models\User;
use Database\Seeders\EvaluationTemplateSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class EvaluationTemplateTest extends TestCase
{
    use RefreshDatabase;

    public function test_default_template_seeder_is_idempotent_and_weights_total_100(): void
    {
        $this->seed(EvaluationTemplateSeeder::class);
        $this->seed(EvaluationTemplateSeeder::class);

        $template = EvaluationTemplate::with('criteria')->sole();
        $this->assertTrue($template->is_default);
        $this->assertCount(9, $template->criteria);
        $this->assertSame(100, $template->criteria->sum('weight'));
        $this->assertSame('Technical skills', $template->criteria->first()->name);
    }

    public function test_admin_creates_template_and_weights_must_total_100(): void
    {
        $admin = User::factory()->admin()->create();

        $component = Livewire::actingAs($admin)->test(Index::class)
            ->call('create')
            ->set('name', 'Backend projects')
            ->set('criteria', [['name' => 'API design', 'description' => '', 'weight' => 60], ['name' => 'Testing', 'description' => '', 'weight' => 30]])
            ->call('save')
            ->assertHasErrors('criteria');
        $this->assertSame(0, EvaluationTemplate::count());

        $component->set('criteria', [['name' => 'API design', 'description' => '', 'weight' => 60], ['name' => 'api design', 'description' => '', 'weight' => 40]])
            ->call('save')
            ->assertHasErrors('criteria.1.name');

        $component->set('criteria', [['name' => 'API design', 'description' => '', 'weight' => 60], ['name' => 'Testing', 'description' => '', 'weight' => 40]])
            ->call('save')
            ->assertHasNoErrors();

        $template = EvaluationTemplate::with('criteria')->sole();
        $this->assertSame(['API design', 'Testing'], $template->criteria->pluck('name')->all());
        $this->assertSame($admin->id, $template->created_by);
    }

    public function test_only_one_default_and_default_cannot_be_archived_or_deleted(): void
    {
        $admin = User::factory()->admin()->create();
        $old = EvaluationTemplate::factory()->default()->withDefaultCriteria()->create();
        $new = EvaluationTemplate::factory()->withDefaultCriteria()->create();

        Livewire::actingAs($admin)->test(Index::class)
            ->call('setArchived', $old->id, true)->assertHasErrors('template')
            ->call('confirmDelete', $old->id)->call('delete')->assertHasErrors('template')
            ->call('edit', $new->id)->set('is_default', true)->call('save')->assertHasNoErrors();

        $this->assertFalse($old->fresh()->is_default);
        $this->assertTrue($new->fresh()->is_default);

        Livewire::actingAs($admin)->test(Index::class)
            ->call('setArchived', $old->id, true)->assertHasNoErrors()
            ->call('confirmDelete', $old->id)->call('delete')->assertHasNoErrors();
        $this->assertModelMissing($old);
    }

    public function test_non_admins_cannot_manage_templates(): void
    {
        foreach ([User::factory()->mentor()->create(), User::factory()->mentee()->create()] as $user) {
            $this->actingAs($user)->get(route('admin.evaluation-templates.index'))->assertForbidden();
        }

        $this->actingAs(User::factory()->admin()->create())->get(route('admin.evaluation-templates.index'))->assertOk();
    }
}
