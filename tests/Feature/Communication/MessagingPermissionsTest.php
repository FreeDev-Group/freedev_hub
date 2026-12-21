<?php

namespace Tests\Feature\Communication;

use App\Actions\Communication\OpenDirectConversation;
use App\Enums\Feature;
use App\Enums\ProjectRole;
use App\Livewire\Messages\Workspace;
use App\Models\User;
use App\Services\Communication\CommunicationAccess;
use App\Services\System\Features;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class MessagingPermissionsTest extends TestCase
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

    public function test_direct_messaging_follows_mentorships_roles_and_projects(): void
    {
        $otherMentor = User::factory()->mentor()->create();
        $otherMentee = User::factory()->mentee()->create();
        $superAdmin = User::factory()->superAdmin()->create();

        $this->assertTrue($this->access()->canDirectMessage($this->mentor, $this->mentee), 'mentor → own mentee');
        $this->assertTrue($this->access()->canDirectMessage($this->mentee, $this->mentor), 'mentee → own mentor');
        $this->assertTrue($this->access()->canDirectMessage($this->mentor, $otherMentor), 'mentor → mentor');
        $this->assertTrue($this->access()->canDirectMessage($this->admin, $otherMentee), 'administrator → anyone');
        $this->assertTrue($this->access()->canDirectMessage($otherMentee, $this->admin), 'anyone → administrator');

        $this->assertFalse($this->access()->canDirectMessage($this->mentor, $otherMentee), 'mentor → someone else\'s mentee');
        $this->assertFalse($this->access()->canDirectMessage($this->mentee, $otherMentee), 'mentee → unrelated mentee');
        $this->assertFalse($this->access()->canDirectMessage($this->mentee, $otherMentor), 'mentee → unrelated mentor');
        $this->assertFalse($this->access()->canDirectMessage($superAdmin, $this->mentee), 'super administrators have no messaging');
        $this->assertFalse($this->access()->canDirectMessage($this->mentee, $superAdmin));
    }

    public function test_members_of_an_open_project_can_talk_until_it_is_closed(): void
    {
        $peer = User::factory()->mentee()->create();
        $project = $this->project([[$this->mentee, ProjectRole::Member], [$peer, ProjectRole::Member]]);

        $this->assertTrue($this->access()->canDirectMessage($this->mentee, $peer));

        $project->forceFill(['closed_at' => now()])->save();
        $this->assertFalse($this->access()->canDirectMessage($this->mentee, $peer));
    }

    public function test_inactive_accounts_cannot_be_contacted(): void
    {
        $this->mentee->update(['is_active' => false]);

        $this->assertFalse($this->access()->canDirectMessage($this->mentor, $this->mentee));
        $this->assertFalse($this->access()->canMessage($this->mentee));
    }

    public function test_unauthorized_direct_conversation_cannot_be_started(): void
    {
        $this->expectException(AuthorizationException::class);
        app(OpenDirectConversation::class)->handle($this->mentee, User::factory()->mentee()->create());
    }

    public function test_one_conversation_per_pair(): void
    {
        $a = $this->direct($this->mentor, $this->mentee);
        $b = $this->direct($this->mentee, $this->mentor);

        $this->assertTrue($a->is($b));
        $this->assertSame(2, $a->participants()->count());
    }

    public function test_reassignment_keeps_history_read_only_for_the_former_mentor(): void
    {
        $conversation = $this->direct($this->mentor, $this->mentee);
        $this->send($this->mentor, $conversation, 'Welcome!');
        $newMentor = User::factory()->mentor()->create();

        $this->reassign($this->mentee, $newMentor);

        $this->assertTrue($this->access()->canView($this->mentor, $conversation), 'history stays readable');
        $this->assertFalse($this->access()->canPost($this->mentor, $conversation->fresh()), 'former mentor can no longer write');
        $this->assertFalse($this->access()->canPost($this->mentee, $conversation->fresh()));
        $this->assertTrue($this->access()->canDirectMessage($newMentor, $this->mentee), 'new mentor can start a conversation');

        $this->expectException(AuthorizationException::class);
        $this->send($this->mentor, $conversation->fresh(), 'Still there?');
    }

    public function test_third_parties_and_administrators_cannot_read_direct_conversations(): void
    {
        $conversation = $this->direct($this->mentor, $this->mentee);
        $this->send($this->mentor, $conversation, 'Private advice');
        $superAdmin = User::factory()->superAdmin()->create();

        foreach ([$this->admin, User::factory()->mentor()->create(), User::factory()->mentee()->create()] as $outsider) {
            $this->actingAs($outsider)->get(route('messages.index', $conversation))->assertForbidden();
        }

        $this->actingAs($superAdmin)->get(route('messages.index'))->assertForbidden();
        $this->actingAs($this->mentee)->get(route('messages.index', $conversation))->assertOk()->assertSee('Private advice');
    }

    public function test_component_actions_reject_conversations_of_others(): void
    {
        $conversation = $this->direct($this->mentor, $this->mentee);
        $message = $this->send($this->mentor, $conversation, 'Hello');
        $outsider = User::factory()->mentee()->create();

        $this->actingAs($outsider);
        Livewire::test(Workspace::class)->call('startEdit', $message->id)->assertForbidden();
        Livewire::test(Workspace::class)->call('toggleState', 'mute', $conversation->id)->assertForbidden();
    }

    public function test_disabling_the_module_hides_and_blocks_it(): void
    {
        app(Features::class)->set(Feature::Communication, false, $this->admin);

        $this->actingAs($this->mentee)->get(route('messages.index'))->assertNotFound();
        $this->assertFalse($this->access()->canMessage($this->mentee));
        $this->actingAs($this->mentee)->get(route('dashboard'))->assertDontSee(route('messages.index'));
    }
}
