<?php

namespace Tests\Feature\Competencies;

use App\Livewire\Admin\Skills\Index;
use App\Models\Skill;
use App\Models\SkillAssessment;
use App\Models\SkillCategory;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class SkillCatalogTest extends TestCase
{
    use RefreshDatabase;

    public function test_only_admins_manage_skills(): void
    {
        $this->actingAs(User::factory()->admin()->create())->get(route('admin.skills.index'))->assertOk();
        $this->actingAs(User::factory()->mentor()->create())->get(route('admin.skills.index'))->assertForbidden();
        $this->actingAs(User::factory()->mentee()->create())->get(route('admin.skills.index'))->assertForbidden();
    }

    public function test_admin_creates_categories_and_skills(): void
    {
        $admin = User::factory()->admin()->create();

        Livewire::actingAs($admin)->test(Index::class)
            ->call('editCategory')
            ->set('categoryName', 'Backend')
            ->call('saveCategory')
            ->assertHasNoErrors();

        $category = SkillCategory::where('name', 'Backend')->firstOrFail();

        Livewire::actingAs($admin)->test(Index::class)
            ->call('editSkill', null, $category->id)
            ->assertSet('skillCategoryId', (string) $category->id)
            ->set('skillName', 'Laravel')
            ->call('saveSkill')
            ->assertHasNoErrors()
            ->assertSee('Laravel');

        Livewire::actingAs($admin)->test(Index::class)
            ->call('editSkill', null, $category->id)
            ->set('skillName', 'Laravel')
            ->call('saveSkill')
            ->assertHasErrors('name');

        $this->assertSame(1, $category->skills()->count());
    }

    public function test_archived_skills_are_hidden_by_default_and_can_be_restored(): void
    {
        $admin = User::factory()->admin()->create();
        $skill = Skill::factory()->create(['name' => 'Legacy jQuery']);

        Livewire::actingAs($admin)->test(Index::class)
            ->call('toggleArchive', $skill->id)
            ->assertDontSee('Legacy jQuery')
            ->set('showArchived', true)
            ->assertSee('Legacy jQuery');
        $this->assertTrue($skill->fresh()->isArchived());

        Livewire::actingAs($admin)->test(Index::class)->call('toggleArchive', $skill->id);
        $this->assertFalse($skill->fresh()->isArchived());
    }

    public function test_used_skills_and_non_empty_categories_cannot_be_deleted(): void
    {
        $admin = User::factory()->admin()->create();
        $used = SkillAssessment::factory()->create()->skill;
        $unused = Skill::factory()->create();

        Livewire::actingAs($admin)->test(Index::class)
            ->call('confirmDelete', 'skill', $used->id)->call('delete')->assertHasErrors('catalog');
        Livewire::actingAs($admin)->test(Index::class)
            ->call('confirmDelete', 'category', $used->skill_category_id)->call('delete')->assertHasErrors('catalog');
        Livewire::actingAs($admin)->test(Index::class)
            ->call('confirmDelete', 'skill', $unused->id)->call('delete')->assertHasNoErrors();

        $this->assertModelExists($used);
        $this->assertModelMissing($unused);
    }
}
