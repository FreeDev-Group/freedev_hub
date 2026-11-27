<?php

namespace Tests\Feature\Projects;

use App\Enums\ProjectRole;
use App\Enums\ProjectStatus;
use App\Livewire\Projects\Index;
use App\Livewire\Projects\Settings;
use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class ProjectManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_project_visibility(): void
    {
        $mentee = User::factory()->mentee()->create();
        $mine = Project::factory()->withLead()->withMentees([$mentee])->create(['name' => 'Mine']);
        $other = Project::factory()->withLead()->create(['name' => 'Other']);

        $this->actingAs($mentee)->get(route('projects.index'))->assertOk()->assertSee('Mine')->assertDontSee('Other');
        $this->actingAs($mentee)->get(route('projects.show', $mine))->assertOk();
        $this->actingAs($mentee)->get(route('projects.show', $other))->assertForbidden();
        $this->actingAs(User::factory()->mentor()->create())->get(route('projects.show', $mine))->assertForbidden();

        $admin = User::factory()->admin()->create();
        $this->actingAs($admin)->get(route('projects.index'))->assertSee('Mine')->assertSee('Other');
        $this->actingAs($admin)->get(route('projects.show', $other))->assertOk();

        $this->actingAs(User::factory()->create())->get(route('projects.index'))->assertForbidden();
    }

    public function test_mentor_creates_project_and_becomes_lead(): void
    {
        $mentor = User::factory()->mentor()->create();

        Livewire::actingAs($mentor)->test(Index::class)
            ->call('create')
            ->set('name', 'Community website')
            ->set('starts_on', '2026-12-01')
            ->set('due_on', '2026-11-01')
            ->call('save')
            ->assertHasErrors('due_on')
            ->set('due_on', '2027-02-01')
            ->call('save')
            ->assertHasNoErrors();

        $project = Project::firstOrFail();
        $this->assertSame(ProjectStatus::Planning, $project->status);
        $this->assertTrue($project->isLead($mentor));
    }

    public function test_mentees_and_admins_cannot_create_projects(): void
    {
        foreach ([User::factory()->mentee()->create(), User::factory()->admin()->create()] as $user) {
            Livewire::actingAs($user)->test(Index::class)->call('create')->assertForbidden();
        }
    }

    public function test_only_leads_manage_settings(): void
    {
        $mentee = User::factory()->mentee()->create();
        $project = Project::factory()->withLead()->withMentees([$mentee])->create();

        Livewire::actingAs($mentee)->test(Settings::class, ['project' => $project])->assertForbidden();
        Livewire::actingAs(User::factory()->admin()->create())->test(Settings::class, ['project' => $project])->assertForbidden();

        $lead = $project->leads()->first();
        Livewire::actingAs($lead)->test(Settings::class, ['project' => $project])
            ->set('status', 'active')
            ->call('save')
            ->assertHasNoErrors();
        $this->assertSame(ProjectStatus::Active, $project->fresh()->status);
    }

    public function test_member_management_rules(): void
    {
        $project = Project::factory()->withLead()->create();
        $lead = $project->leads()->first();
        $mentee = User::factory()->mentee()->create();
        $mentor = User::factory()->mentor()->create();

        $component = Livewire::actingAs($lead)->test(Settings::class, ['project' => $project]);

        $component->set('member_role', 'member')->set('member_id', (string) $mentee->id)->call('addMember')->assertHasNoErrors();
        $component->set('member_role', 'member')->set('member_id', (string) $mentee->id)->call('addMember')->assertHasErrors('member_id');
        $component->set('member_role', 'lead')->set('member_id', (string) User::factory()->mentee()->create()->id)->call('addMember')->assertHasErrors('member_id');
        $component->set('member_role', 'lead')->set('member_id', (string) $mentor->id)->call('addMember')->assertHasNoErrors();

        $this->assertSame(ProjectRole::Member, $project->roleOf($mentee));
        $this->assertSame(ProjectRole::Lead, $project->roleOf($mentor));

        // Cannot remove a mentee with open tasks.
        Task::factory()->assignedTo($mentee)->create(['project_id' => $project->id]);
        $menteeMembership = $project->memberships()->where('user_id', $mentee->id)->first();
        $component->call('removeMember', $menteeMembership->id)->assertHasErrors('member_id');

        // Cannot remove the last lead.
        $component->call('removeMember', $project->memberships()->where('user_id', $mentor->id)->first()->id)->assertHasNoErrors();
        $component->call('removeMember', $project->memberships()->where('user_id', $lead->id)->first()->id)->assertHasErrors('member_id');

        $this->assertTrue($project->fresh()->isLead($lead));
    }

    public function test_repository_association_normalizes_and_validates(): void
    {
        $project = Project::factory()->withLead()->create();
        $component = Livewire::actingAs($project->leads()->first())->test(Settings::class, ['project' => $project]);

        $component->set('repository', 'https://github.com/freedev/hub.git')->call('addRepository')->assertHasNoErrors();
        $component->set('repository', 'freedev/hub')->call('addRepository')->assertHasErrors('repository');
        $component->set('repository', 'not a repo')->call('addRepository')->assertHasErrors('repository');

        $this->assertSame(['freedev/hub'], $project->repositories()->pluck('full_name')->all());
    }
}
