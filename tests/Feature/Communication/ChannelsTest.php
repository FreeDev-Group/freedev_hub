<?php

namespace Tests\Feature\Communication;

use App\Actions\Communication\ArchiveChannel;
use App\Actions\Communication\OpenPlanDiscussion;
use App\Actions\Communication\SaveChannel;
use App\Enums\ConversationType;
use App\Enums\NotificationType;
use App\Enums\PlanStatus;
use App\Enums\ProjectRole;
use App\Livewire\Messages\Workspace;
use App\Models\Cohort;
use App\Models\Conversation;
use App\Models\DevelopmentPlan;
use App\Models\User;
use App\Services\Communication\CommunicationAccess;
use App\Services\Communication\ConversationInbox;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class ChannelsTest extends TestCase
{
    use CommunicationTestHelpers, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpPeople();
    }

    private function access(): CommunicationAccess
    {
        return app(CommunicationAccess::class);
    }

    public function test_project_members_get_default_channels_and_outsiders_do_not(): void
    {
        $project = $this->project([[$this->mentor, ProjectRole::Lead], [$this->mentee, ProjectRole::Member]]);
        app(ConversationInbox::class)->syncStates($this->mentee);

        $slugs = Conversation::where('project_id', $project->id)->pluck('slug')->sort()->values()->all();
        $this->assertSame(['announcements', 'general', 'questions', 'technical'], $slugs);

        $general = $this->projectChannel($project);
        $this->assertTrue($this->access()->canView($this->mentee, $general));
        $this->assertTrue($this->access()->canPost($this->mentee, $general));
        $this->actingAs(User::factory()->mentee()->create())->get(route('messages.index', $general))->assertForbidden();
        $this->actingAs($this->mentee)->get(route('messages.index', ['project' => $project->id]))->assertRedirect(route('messages.index', $general));
    }

    public function test_removed_members_lose_access_immediately(): void
    {
        $project = $this->project([[$this->mentor, ProjectRole::Lead], [$this->mentee, ProjectRole::Member]]);
        $general = $this->projectChannel($project);
        $this->send($this->mentee, $general, 'Hello team');

        $project->memberships()->where('user_id', $this->mentee->id)->delete();

        $this->assertFalse($this->access()->canView($this->mentee, $general));
        $this->assertNotContains($general->id, $this->access()->memberConversations($this->mentee)->pluck('conversations.id')->all());
        $this->actingAs($this->mentee)->get(route('messages.index', $general))->assertForbidden();
    }

    public function test_announcement_channels_are_read_only_for_members(): void
    {
        $project = $this->project([[$this->mentor, ProjectRole::Lead], [$this->mentee, ProjectRole::Member]]);
        $announcements = $this->projectChannel($project, 'announcements');

        $this->assertTrue($this->access()->canPost($this->mentor, $announcements));
        $this->assertFalse($this->access()->canPost($this->mentee, $announcements));
        $this->assertTrue($this->access()->canView($this->mentee, $announcements));
    }

    public function test_only_leads_create_custom_channels_and_members_are_told(): void
    {
        $project = $this->project([[$this->mentor, ProjectRole::Lead], [$this->mentee, ProjectRole::Member]]);

        $channel = app(SaveChannel::class)->create($this->mentor, ConversationType::Project, $project->id, ['name' => 'Release planning', 'kind' => 'custom']);
        $this->assertSame('release-planning', $channel->slug);
        $this->assertContains(NotificationType::ChannelCreated->value, $this->kinds($this->mentee));

        $this->expectException(AuthorizationException::class);
        app(SaveChannel::class)->create($this->mentee, ConversationType::Project, $project->id, ['name' => 'Mentees only', 'kind' => 'custom']);
    }

    public function test_cohort_channels_follow_cohort_membership_and_mentorships(): void
    {
        $cohort = Cohort::factory()->create();
        $this->mentee->update(['cohort_id' => $cohort->id]);
        $general = $this->cohortChannel($cohort);
        $outsiderMentor = User::factory()->mentor()->create();

        $this->assertTrue($this->access()->canView($this->mentee, $general));
        $this->assertTrue($this->access()->canView($this->mentor, $general), 'mentor of a cohort mentee');
        $this->assertTrue($this->access()->canManage($this->mentor, $general));
        $this->assertFalse($this->access()->canManage($this->mentee, $general));
        $this->assertFalse($this->access()->canView($outsiderMentor, $general));
        $this->assertFalse($this->access()->canPost($this->mentee, $this->cohortChannel($cohort, 'announcements')), 'mentor announcements only');

        // Membership changes take effect at once.
        $this->mentee->update(['cohort_id' => Cohort::factory()->create()->id]);
        $this->assertFalse($this->access()->canView($this->mentee->fresh(), $general));
        $this->assertFalse($this->access()->canView($this->mentor, $general), 'the mentor no longer mentors anyone in that cohort');
    }

    public function test_moderators_open_organizational_channels_but_not_private_conversations(): void
    {
        $project = $this->project([[$this->mentor, ProjectRole::Lead]]);
        $general = $this->projectChannel($project);
        $direct = $this->direct($this->mentor, $this->mentee);

        $this->assertTrue($this->access()->canView($this->admin, $general));
        $this->assertFalse($this->access()->canPost($this->admin, $general), 'not a project member');
        $this->assertFalse($this->access()->canView($this->admin, $direct));
        $this->assertNotContains($general->id, $this->access()->memberConversations($this->admin)->pluck('conversations.id')->all(), 'not listed in their workspace');
    }

    public function test_archived_channels_stay_readable_but_refuse_messages(): void
    {
        $project = $this->project([[$this->mentor, ProjectRole::Lead], [$this->mentee, ProjectRole::Member]]);
        $general = $this->projectChannel($project);

        app(ArchiveChannel::class)->handle($this->admin, $general, true);

        $this->assertTrue($this->access()->canView($this->mentee, $general->fresh()));
        $this->assertFalse($this->access()->canPost($this->mentee, $general->fresh()));
        $this->assertDatabaseHas('audit_logs', ['action' => 'communication.channel_archived', 'subject_id' => $general->id]);

        $this->expectException(AuthorizationException::class);
        app(ArchiveChannel::class)->handle($this->mentor, $general->fresh(), false); // default channels: moderators only
    }

    public function test_plan_discussions_are_private_to_the_mentee_and_active_mentor(): void
    {
        $plan = DevelopmentPlan::create(['mentee_id' => $this->mentee->id, 'created_by' => $this->mentor->id, 'title' => 'Backend plan', 'status' => PlanStatus::Active]);
        $conversation = app(OpenPlanDiscussion::class)->handle($this->mentor, $plan);

        $this->assertTrue($this->access()->canPost($this->mentee, $conversation));
        $this->assertTrue($this->access()->canPost($this->mentor, $conversation));
        $this->assertFalse($this->access()->canView($this->admin, $conversation), 'plan monitoring does not open the discussion');

        $newMentor = User::factory()->mentor()->create();
        $this->reassign($this->mentee, $newMentor);
        $this->assertFalse($this->access()->canView($this->mentor, $conversation->fresh()), 'former mentor loses access');
        $this->assertTrue($this->access()->canView($newMentor, $conversation->fresh()));
    }

    public function test_draft_plan_discussions_are_hidden_from_the_mentee(): void
    {
        $plan = DevelopmentPlan::create(['mentee_id' => $this->mentee->id, 'created_by' => $this->mentor->id, 'title' => 'Draft', 'status' => PlanStatus::Draft]);
        $conversation = app(OpenPlanDiscussion::class)->handle($this->mentor, $plan);

        $this->assertFalse($this->access()->canView($this->mentee, $conversation));
    }

    public function test_lead_creates_a_channel_from_the_workspace(): void
    {
        $project = $this->project([[$this->mentor, ProjectRole::Lead], [$this->mentee, ProjectRole::Member]]);

        Livewire::actingAs($this->mentor)->test(Workspace::class)
            ->call('openChannelForm', 'project:'.$project->id)
            ->set('channelName', 'Deployments')->set('channelKind', 'technical')
            ->call('saveChannel')
            ->assertRedirect();

        $this->assertDatabaseHas('conversations', ['project_id' => $project->id, 'name' => 'Deployments', 'kind' => 'technical']);

        Livewire::actingAs($this->mentee)->test(Workspace::class)
            ->call('openChannelForm', 'project:'.$project->id)
            ->set('channelName', 'Sneaky')
            ->call('saveChannel')
            ->assertForbidden();
    }
}
