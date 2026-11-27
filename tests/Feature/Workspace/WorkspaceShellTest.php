<?php

namespace Tests\Feature\Workspace;

use App\Enums\WorkStatus;
use App\Livewire\Admin\Users\Index as UserIndex;
use App\Livewire\Calendar\Index as CalendarIndex;
use App\Livewire\Projects\Index as ProjectIndex;
use App\Models\DevelopmentGoal;
use App\Models\Mentorship;
use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use App\Services\CalendarEvents;
use App\Services\OperationalInbox;
use App\Support\QuickActions;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class WorkspaceShellTest extends TestCase
{
    use RefreshDatabase;

    public function test_top_bar_renders_for_every_role(): void
    {
        foreach ([User::factory()->admin()->create(), User::factory()->mentor()->create(), User::factory()->mentee()->create()] as $user) {
            $this->actingAs($user)->get(route('dashboard'))->assertOk()
                ->assertSee(__('Search (Ctrl+K)'))
                ->assertSee(route('inbox'));
        }
    }

    public function test_quick_actions_follow_permissions(): void
    {
        $labels = fn (User $u) => array_column(QuickActions::for($u), 'label');

        $this->assertContains('New user', $labels(User::factory()->admin()->create()));
        $this->assertNotContains('New project', $labels(User::factory()->admin()->create()));
        $this->assertContains('New project', $labels(User::factory()->mentor()->create()));
        $this->assertNotContains('New training', $labels(User::factory()->mentee()->create()));
    }

    public function test_new_query_parameter_opens_form_only_when_authorized(): void
    {
        Livewire::withQueryParams(['new' => 1])->actingAs(User::factory()->mentor()->create())
            ->test(ProjectIndex::class)->assertSet('openOnLoad', true)
            ->call('create')->assertSet('openOnLoad', false);

        Livewire::withQueryParams(['new' => 1])->actingAs(User::factory()->mentee()->create())
            ->test(ProjectIndex::class)->assertSet('openOnLoad', false);
    }

    public function test_language_selector_updates_locale(): void
    {
        $user = User::factory()->mentee()->create(['locale' => 'en']);

        $this->actingAs($user)->post(route('locale.update'), ['locale' => 'fr'])->assertRedirect();
        $this->assertSame('fr', $user->fresh()->locale);
        $this->actingAs($user)->post(route('locale.update'), ['locale' => 'xx'])->assertSessionHasErrors('locale');
    }

    public function test_user_list_sorting_is_whitelisted(): void
    {
        User::factory()->mentee()->create(['name' => 'Aaron First']);
        User::factory()->mentee()->create(['name' => 'Zed Last']);

        Livewire::actingAs(User::factory()->admin()->create(['name' => 'Mia Admin']))->test(UserIndex::class)
            ->call('sort', 'name')->call('sort', 'name')
            ->assertSet('sortDirection', 'desc')
            ->assertSeeInOrder(['Zed Last', 'Aaron First'])
            ->call('sort', 'password')
            ->assertSet('sortBy', 'name');
    }

    public function test_inbox_lists_actionable_items_per_role(): void
    {
        $mentee = User::factory()->mentee()->create();
        $project = Project::factory()->withLead()->withMentees([$mentee])->create();
        $lead = $project->leads()->first();
        Task::factory()->assignedTo($mentee)->create(['project_id' => $project->id, 'title' => 'Blocked thing', 'status' => WorkStatus::InProgress, 'blocked_at' => now(), 'blocked_reason' => 'Waiting']);
        Task::factory()->assignedTo($mentee)->create(['project_id' => $project->id, 'title' => 'Fix review notes', 'status' => WorkStatus::ChangesRequested]);

        $this->actingAs($lead)->get(route('inbox'))->assertOk()->assertSee('Blocked thing')->assertDontSee('Fix review notes');
        $this->actingAs($mentee)->get(route('inbox'))->assertOk()->assertSee('Fix review notes');
        $this->assertGreaterThan(0, app(OperationalInbox::class)->count($mentee));

        $outsider = User::factory()->mentor()->create();
        $this->actingAs($outsider)->get(route('inbox'))->assertOk()->assertDontSee('Blocked thing')->assertSee(__('Inbox zero'));
    }

    public function test_calendar_shows_only_authorized_dated_records(): void
    {
        $mentee = User::factory()->mentee()->create();
        $project = Project::factory()->withLead()->withMentees([$mentee])->create();
        Task::factory()->assignedTo($mentee)->create(['project_id' => $project->id, 'title' => 'My deadline', 'due_on' => today()]);
        Task::factory()->create(['project_id' => $project->id, 'title' => 'Not mine', 'due_on' => today()]);
        $other = User::factory()->mentee()->create();
        DevelopmentGoal::create(['mentee_id' => $other->id, 'created_by' => $project->leads()->first()->id, 'title' => 'Other goal', 'due_on' => today(), 'status' => 'open']);

        $titles = app(CalendarEvents::class)->between($mentee, CarbonImmutable::today()->startOfMonth(), CarbonImmutable::today()->endOfMonth())->pluck('title');
        $this->assertContains('My deadline', $titles);
        $this->assertNotContains('Not mine', $titles);
        $this->assertNotContains('Other goal', $titles);

        $mentor = User::factory()->mentor()->create();
        Mentorship::factory()->create(['mentor_id' => $mentor->id, 'mentee_id' => $other->id]);
        $this->assertContains('Other goal', app(CalendarEvents::class)->between($mentor, CarbonImmutable::today()->startOfMonth(), CarbonImmutable::today()->endOfMonth())->pluck('title'));

        foreach (['month', 'week', 'agenda'] as $view) {
            Livewire::actingAs($mentee)->test(CalendarIndex::class)->set('view', $view)->assertSee('My deadline');
        }

        $this->actingAs(User::factory()->superAdmin()->create())->get(route('calendar'))->assertForbidden();
    }
}
