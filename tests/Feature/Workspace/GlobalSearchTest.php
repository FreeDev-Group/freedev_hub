<?php

namespace Tests\Feature\Workspace;

use App\Livewire\GlobalSearch;
use App\Models\Mentorship;
use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use App\Services\Search\GlobalSearch as SearchService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class GlobalSearchTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return list<string>
     */
    private function titles(User $user, string $term): array
    {
        return collect(app(SearchService::class)->search($user, $term))->pluck('items')->flatten(1)->pluck('title')->all();
    }

    public function test_results_are_limited_to_authorized_records(): void
    {
        $mentee = User::factory()->mentee()->create(['name' => 'Zora Member']);
        $mine = Project::factory()->withLead()->withMentees([$mentee])->create(['name' => 'Zebra portal']);
        Project::factory()->withLead()->create(['name' => 'Zebra secret']);
        Task::factory()->create(['project_id' => $mine->id, 'title' => 'Zebra login page']);
        $mentor = $mine->leads()->first();

        $this->assertEqualsCanonicalizing(['Zebra portal', 'Zebra login page'], $this->titles($mentee, 'Zebra'));
        $this->assertNotContains('Zebra secret', $this->titles($mentor, 'Zebra'));
        $this->assertContains('Zebra secret', $this->titles(User::factory()->admin()->create(), 'Zebra'));

        // Mentors find only the mentees they currently mentor.
        $this->assertNotContains('Zora Member', $this->titles($mentor, 'Zora'));
        Mentorship::factory()->create(['mentor_id' => $mentor->id, 'mentee_id' => $mentee->id]);
        $this->assertContains('Zora Member', $this->titles($mentor, 'Zora'));
    }

    public function test_admins_find_users_but_not_super_admins(): void
    {
        User::factory()->mentor()->create(['name' => 'Quentin Mentor']);
        User::factory()->superAdmin()->create(['name' => 'Quentin Root']);

        $titles = $this->titles(User::factory()->admin()->create(), 'Quentin');
        $this->assertContains('Quentin Mentor', $titles);
        $this->assertNotContains('Quentin Root', $titles);
        $this->assertSame([], $this->titles(User::factory()->mentee()->create(), 'Quentin'));
    }

    public function test_short_terms_and_like_wildcards_return_nothing(): void
    {
        Project::factory()->withLead()->create(['name' => 'Anything']);
        $admin = User::factory()->admin()->create();

        $this->assertSame([], app(SearchService::class)->search($admin, 'a'));
        $this->assertSame([], $this->titles($admin, '%%'));
    }

    public function test_palette_lists_role_based_commands(): void
    {
        $mentor = User::factory()->mentor()->create();
        Livewire::actingAs($mentor)->test(GlobalSearch::class)
            ->assertSee('New project')
            ->assertSee('Review submissions')
            ->assertDontSee('New user')
            ->set('query', 'review')
            ->assertSee('Review center');

        Livewire::actingAs(User::factory()->mentee()->create())->test(GlobalSearch::class)
            ->assertDontSee('New project');
    }
}
