<?php

namespace Tests\Feature\Communication;

use App\Actions\Communication\DeleteMessage;
use App\Actions\Communication\EditMessage;
use App\Actions\Communication\SendMessage;
use App\Actions\Communication\TogglePin;
use App\Actions\Communication\ToggleReaction;
use App\Enums\ProjectRole;
use App\Enums\WorkStatus;
use App\Livewire\Messages\Search;
use App\Livewire\Messages\Workspace;
use App\Models\Message;
use App\Models\Task;
use App\Models\User;
use App\Services\Communication\ConversationInbox;
use App\Services\Search\GlobalSearch;
use App\Services\System\SystemSettings;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

class MessagesTest extends TestCase
{
    use CommunicationTestHelpers, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpPeople();
        $this->mentee->update(['username' => 'mia']);
    }

    public function test_content_is_sanitized_and_rendered_as_markdown(): void
    {
        $conversation = $this->direct($this->mentor, $this->mentee);
        $message = $this->send($this->mentor, $conversation, "**Bold** <script>alert(1)</script> [x](javascript:alert(1)) <img src=x onerror=alert(1)>\n\n```php\necho 1;\n```");

        $this->assertStringContainsString('<strong>Bold</strong>', $message->html);
        $this->assertStringNotContainsString('<script', $message->html);
        $this->assertStringNotContainsString('javascript:', $message->html);
        $this->assertStringNotContainsString('<img', $message->html);
        $this->assertStringContainsString('<code class="language-php">', $message->html);
    }

    public function test_mentions_only_resolve_to_people_who_can_read_the_conversation(): void
    {
        $outsider = User::factory()->mentee()->create(['username' => 'eve']);
        $conversation = $this->direct($this->mentor, $this->mentee);

        $message = $this->send($this->mentor, $conversation, 'Hi @mia, see `@eve` and @eve and @nobody.');

        $this->assertSame([$this->mentee->id], $message->mentions()->pluck('user_id')->all());
        $this->assertStringContainsString('<span class="msg-mention" data-user="'.$this->mentee->id.'">@mia</span>', $message->html);
        $this->assertStringNotContainsString('data-user="'.$outsider->id.'"', $message->html);
    }

    public function test_github_issue_and_pull_request_links_become_references(): void
    {
        $conversation = $this->direct($this->mentor, $this->mentee);
        $message = $this->send($this->mentor, $conversation, 'See https://github.com/freedev/hub/pull/42 and https://github.com/freedev/hub/issues/7');

        $this->assertEqualsCanonicalizing(['github_pull', 'github_issue'], collect($message->references)->pluck('type')->all());
        $this->assertSame(42, collect($message->references)->firstWhere('type', 'github_pull')['number']);
    }

    public function test_replies_edits_and_history(): void
    {
        $conversation = $this->direct($this->mentor, $this->mentee);
        $question = $this->send($this->mentee, $conversation, 'Can we meet?');
        $reply = $this->send($this->mentor, $conversation, 'Yes, tomorrow', ['reply' => $question->id]);

        $this->assertTrue($reply->parent->is($question));

        $edited = app(EditMessage::class)->handle($this->mentor, $reply, 'Yes, Thursday');
        $this->assertSame('Yes, Thursday', $edited->body);
        $this->assertNotNull($edited->edited_at);
        $this->assertSame(['Yes, tomorrow'], $edited->revisions()->pluck('body')->all());

        $this->expectException(AuthorizationException::class);
        app(EditMessage::class)->handle($this->mentee, $reply->fresh(), 'Hijack');
    }

    public function test_edit_window_is_configurable(): void
    {
        app(SystemSettings::class)->update('communication', ['communication.edit_window_minutes' => 10], null);
        $conversation = $this->direct($this->mentor, $this->mentee);
        $message = $this->send($this->mentor, $conversation, 'Typo');

        $this->travel(11)->minutes();

        $this->expectException(AuthorizationException::class);
        app(EditMessage::class)->handle($this->mentor, $message->fresh(), 'Fixed');
    }

    public function test_deleting_clears_content_and_files_for_everyone(): void
    {
        Storage::fake('local');
        $conversation = $this->direct($this->mentor, $this->mentee);
        $message = $this->send($this->mentor, $conversation, 'Secret', ['files' => [UploadedFile::fake()->create('notes.pdf', 10, 'application/pdf')]]);
        $path = $message->attachments()->first()->path;
        Storage::disk('local')->assertExists($path);

        app(DeleteMessage::class)->handle($this->mentor, $message);

        $message->refresh();
        $this->assertTrue($message->isDeleted());
        $this->assertSame('', $message->body);
        $this->assertSame(0, $message->attachments()->count());
        Storage::disk('local')->assertMissing($path);

        $other = $this->send($this->mentor, $conversation, 'Another');
        $this->expectException(AuthorizationException::class);
        app(DeleteMessage::class)->handle($this->mentee, $other);
    }

    public function test_reactions_use_a_fixed_palette_and_toggle(): void
    {
        $conversation = $this->direct($this->mentor, $this->mentee);
        $message = $this->send($this->mentor, $conversation, 'Done!');

        $this->assertTrue(app(ToggleReaction::class)->handle($this->mentee, $message, '🎉'));
        $this->assertFalse(app(ToggleReaction::class)->handle($this->mentee, $message, '🎉'));
        $this->assertSame(0, $message->reactions()->count());

        $this->expectException(ValidationException::class);
        app(ToggleReaction::class)->handle($this->mentee, $message, '<b>');
    }

    public function test_project_leads_pin_messages_members_cannot(): void
    {
        $project = $this->project([[$this->mentor, ProjectRole::Lead], [$this->mentee, ProjectRole::Member]]);
        $general = $this->projectChannel($project);
        $message = $this->send($this->mentee, $general, 'Setup guide: ...');

        $this->assertTrue(app(TogglePin::class)->handle($this->mentor, $message));

        $this->expectException(AuthorizationException::class);
        app(TogglePin::class)->handle($this->mentee, $message->fresh());
    }

    public function test_rate_limit_and_duplicate_protection(): void
    {
        $conversation = $this->direct($this->mentor, $this->mentee);
        $this->send($this->mentor, $conversation, 'Same text');

        try {
            app(SendMessage::class)->handle($this->mentor, $conversation, 'Same text');
            $this->fail('Duplicate accepted');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('body', $e->errors());
        }

        config(['communication.rate_limits.messages_per_minute' => 2]);
        $this->send($this->mentor, $conversation, 'one');
        $this->expectException(ValidationException::class);
        app(SendMessage::class)->handle($this->mentor, $conversation, 'three');
    }

    public function test_unread_counters_and_read_receipts(): void
    {
        $conversation = $this->direct($this->mentor, $this->mentee);
        $this->send($this->mentor, $conversation, 'First');
        $this->send($this->mentor, $conversation, 'Second');
        $inbox = app(ConversationInbox::class);

        $this->assertSame(1, $inbox->unreadConversations($this->mentee));
        $this->assertSame(2, (int) $inbox->query($this->mentee, 'unread')->first()->unread_count);
        $this->assertSame(0, $inbox->unreadConversations($this->mentor), 'own messages are never unread');

        Livewire::actingAs($this->mentee)->test(Workspace::class, ['conversation' => $conversation])->assertSee('Second');
        $this->assertSame(0, $inbox->unreadConversations($this->mentee));

        Livewire::actingAs($this->mentor)->test(Workspace::class, ['conversation' => $conversation])->assertSee(__('Seen'));
    }

    public function test_mute_archive_and_pin_are_personal(): void
    {
        $conversation = $this->direct($this->mentor, $this->mentee);
        $this->send($this->mentor, $conversation, 'Hello');

        Livewire::actingAs($this->mentee)->test(Workspace::class)
            ->call('toggleState', 'archive', $conversation->id)
            ->call('toggleState', 'mute', $conversation->id);

        $inbox = app(ConversationInbox::class);
        $this->assertSame(0, $inbox->query($this->mentee)->count(), 'archived conversations leave the main list');
        $this->assertSame(1, $inbox->query($this->mentee, 'archived')->count());
        $this->assertSame(1, $inbox->query($this->mentor)->count(), 'the other participant is not affected');

        $this->send($this->mentor, $conversation, 'Are you there?');
        $this->assertSame(1, $inbox->query($this->mentee)->count(), 'a new direct message restores the conversation');
        $this->assertSame(0, $inbox->unreadConversations($this->mentee), 'muted conversations are not counted');
    }

    public function test_joining_an_old_channel_does_not_flood_unread_counters(): void
    {
        $project = $this->project([[$this->mentor, ProjectRole::Lead]]);
        $general = $this->projectChannel($project);
        $this->send($this->mentor, $general, 'Old news');
        $project->memberships()->create(['user_id' => $this->mentee->id, 'role' => ProjectRole::Member]);

        app(ConversationInbox::class)->syncStates($this->mentee);

        $this->assertSame(0, app(ConversationInbox::class)->unreadConversations($this->mentee));
        $this->assertTrue(app(ConversationInbox::class)->query($this->mentee)->get()->contains('id', $general->id));
    }

    public function test_search_only_covers_the_users_own_conversations(): void
    {
        $conversation = $this->direct($this->mentor, $this->mentee);
        $this->send($this->mentor, $conversation, 'The deployment password policy');
        $otherMentor = User::factory()->mentor()->create();

        Livewire::actingAs($this->mentee)->test(Search::class)->set('term', 'deployment')->assertSee('The deployment password policy');
        Livewire::actingAs($otherMentor)->test(Search::class)->set('term', 'deployment')->assertDontSee('The deployment password policy');
        Livewire::actingAs($this->admin)->test(Search::class)->set('term', 'deployment')->assertDontSee('The deployment password policy');

        $groups = collect(app(GlobalSearch::class)->search($this->mentee, 'deployment'))->keyBy('key');
        $this->assertTrue($groups->has('messages'));
        $this->assertFalse(collect(app(GlobalSearch::class)->search($this->admin, 'deployment'))->keyBy('key')->has('messages'));
    }

    public function test_search_filters_by_sender_and_conversation(): void
    {
        $conversation = $this->direct($this->mentor, $this->mentee);
        $this->send($this->mentor, $conversation, 'Mentor note about tests');
        $this->send($this->mentee, $conversation, 'Mentee note about tests');

        Livewire::actingAs($this->mentee)->test(Search::class)
            ->set('term', 'tests')->set('sender', 'Ada')
            ->assertSee('Mentor note about tests')->assertDontSee('Mentee note about tests');
    }

    public function test_referencing_a_task_never_changes_it(): void
    {
        $project = $this->project([[$this->mentor, ProjectRole::Lead], [$this->mentee, ProjectRole::Member]]);
        $task = Task::factory()->create(['project_id' => $project->id, 'status' => WorkStatus::PendingReview]);
        $general = $this->projectChannel($project);

        $message = $this->send($this->mentor, $general, 'Validated, great job!', ['reference' => 'task:'.$task->id]);

        $this->assertTrue($message->subject->is($task));
        $this->assertSame(WorkStatus::PendingReview, $task->fresh()->status, 'messages never validate work');
        $this->assertDatabaseCount('reviews', 0);
        $this->assertDatabaseCount('skill_assessments', 0);
    }

    public function test_records_the_sender_cannot_see_cannot_be_shared(): void
    {
        $foreign = Task::factory()->create();
        $conversation = $this->direct($this->mentor, $this->mentee);

        $this->expectException(ValidationException::class);
        $this->send($this->mentee, $conversation, 'Look', ['reference' => 'task:'.$foreign->id]);
    }

    public function test_message_composer_sends_from_the_workspace(): void
    {
        $conversation = $this->direct($this->mentor, $this->mentee);

        Livewire::actingAs($this->mentee)->test(Workspace::class, ['conversation' => $conversation])
            ->set('body', 'Hello from the composer')
            ->call('send')
            ->assertHasNoErrors()
            ->assertSet('body', '')
            ->assertSee('Hello from the composer');

        $this->assertDatabaseHas('messages', ['conversation_id' => $conversation->id, 'user_id' => $this->mentee->id, 'body' => 'Hello from the composer']);
    }

    public function test_deep_link_to_a_message_loads_it(): void
    {
        $conversation = $this->direct($this->mentor, $this->mentee);
        $first = $this->send($this->mentor, $conversation, 'Very first message');
        for ($i = 0; $i < 45; $i++) {
            Message::create(['conversation_id' => $conversation->id, 'user_id' => $this->mentor->id, 'body' => "filler {$i}", 'html' => "<p>filler {$i}</p>"]);
        }

        $this->actingAs($this->mentee)->get(route('messages.index', ['conversation' => $conversation, 'message' => $first->id]))
            ->assertOk()->assertSee('Very first message');
    }
}
