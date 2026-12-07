<?php

namespace Tests\Feature\AI;

use App\Enums\AiMessageStatus;
use App\Enums\Feature;
use App\Enums\Permission;
use App\Jobs\GenerateAiResponse;
use App\Livewire\AI\Chat;
use App\Models\AiConversation;
use App\Models\AiMessage;
use App\Models\AiUsageLog;
use App\Models\User;
use App\Services\System\Features;
use App\Services\System\SystemSettings;
use App\Support\Navigation;
use Illuminate\Support\Facades\Queue;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Livewire;

class ChatTest extends AiTestCase
{
    public function test_assistant_is_available_to_admins_mentors_and_mentees_only(): void
    {
        foreach ([User::factory()->admin()->create(), User::factory()->mentor()->create(), User::factory()->mentee()->create()] as $user) {
            $this->assertTrue($user->can(Permission::UseAi->value));
            $this->actingAs($user)->get(route('ai.index'))->assertOk()->assertSee(__('How can I help you learn today?'));
            $this->assertContains('ai.index', collect(Navigation::for($user))->flatten(1)->pluck('route')->all());
        }

        $root = User::factory()->superAdmin()->create();
        $this->assertFalse($root->can(Permission::UseAi->value));
        $this->assertTrue($root->can(Permission::ManageAi->value));
        $this->actingAs($root)->get(route('ai.index'))->assertForbidden();
        $this->actingAs(User::factory()->create())->get(route('ai.index'))->assertForbidden();
    }

    public function test_disabled_module_is_hidden_and_blocked_and_keeps_data(): void
    {
        $user = User::factory()->mentee()->create();
        $conversation = AiConversation::factory()->create(['user_id' => $user->id]);
        $component = Livewire::actingAs($user)->test(Chat::class);

        app(Features::class)->set(Feature::AiAssistant, false, null);

        $this->actingAs($user)->get(route('ai.index'))->assertNotFound();
        $this->actingAs($user)->get(route('ai.index', $conversation))->assertNotFound();
        $this->assertNotContains('ai.index', collect(Navigation::for($user))->flatten(1)->pluck('route')->all());

        // An open page cannot send anymore.
        $component->set('prompt', 'Hello')->call('send')->assertHasErrors('prompt');
        $this->assertSame(0, AiMessage::count());
        $this->assertModelExists($conversation);
    }

    public function test_module_is_disabled_by_default(): void
    {
        config(['ai.enabled' => false]);

        $this->assertFalse(app(Features::class)->enabled(Feature::AiAssistant));
        $this->actingAs(User::factory()->mentee()->create())->get(route('ai.index'))->assertNotFound();
    }

    public function test_sending_creates_a_conversation_and_queues_the_answer(): void
    {
        Queue::fake();
        $user = User::factory()->mentor()->create();

        $component = Livewire::actingAs($user)->test(Chat::class)
            ->set('prompt', 'Explain dependency injection')
            ->call('send')
            ->assertHasNoErrors()
            ->assertSet('prompt', '');

        $conversation = AiConversation::sole();
        $component->assertSet('conversationId', $conversation->id)
            ->assertSee('Explain dependency injection')
            ->assertSee(__('Waiting for the assistant…'))
            ->assertSee(__('Stop'));
        $this->assertSame($user->id, $conversation->user_id);
        Queue::assertPushed(GenerateAiResponse::class, 1);
    }

    public function test_completed_answer_renders_sanitized_markdown(): void
    {
        $user = User::factory()->mentee()->create();
        $conversation = AiConversation::factory()->create(['user_id' => $user->id]);
        AiMessage::factory()->create(['ai_conversation_id' => $conversation->id, 'content' => 'Show me <b>code</b>']);
        AiMessage::factory()->assistant()->create([
            'ai_conversation_id' => $conversation->id,
            'content' => "**Bold** <script>alert('x')</script> [click](javascript:alert(1)) ![pixel](https://tracker.test/p.png)\n\n```php\necho '<img src=x onerror=alert(1)>';\n```",
            'duration_ms' => 4200,
        ]);

        $html = $this->actingAs($user)->get(route('ai.index', $conversation))->assertOk()->getContent();

        $this->assertStringContainsString('<strong>Bold</strong>', $html);
        $this->assertStringContainsString('<code class="language-php">', $html);
        $this->assertStringContainsString('Show me &lt;b&gt;code&lt;/b&gt;', $html);
        $this->assertStringNotContainsString("<script>alert('x')</script>", $html);
        $this->assertStringNotContainsString('<img src=x', $html);
        $this->assertStringNotContainsString('href="javascript:', $html);
        $this->assertStringNotContainsString('<img src="https://tracker.test', $html);
        $this->assertStringContainsString('4.2 s', $html);
    }

    public function test_users_never_access_other_users_conversations(): void
    {
        Queue::fake();
        $owner = User::factory()->mentee()->create();
        $other = User::factory()->mentor()->create();
        $admin = User::factory()->admin()->create();
        $conversation = AiConversation::factory()->create(['user_id' => $owner->id, 'title' => 'Private homework']);
        $answer = AiMessage::factory()->assistant(AiMessageStatus::Failed)->create(['ai_conversation_id' => $conversation->id]);

        foreach ([$other, $admin] as $intruder) {
            $this->actingAs($intruder)->get(route('ai.index', $conversation))->assertForbidden();
            $this->actingAs($intruder)->get(route('ai.index'))->assertOk()->assertDontSee('Private homework');

            // Every action is scoped to the current user's conversations.
            foreach ([['retry', $answer->id], ['stop', $answer->id], ['startRename', $conversation->id], ['confirmDelete', $conversation->id]] as [$method, $id]) {
                Livewire::actingAs($intruder)->test(Chat::class)->call($method, $id)->assertNotFound();
            }
        }

        $this->assertModelExists($conversation);
        $this->assertSame(AiMessageStatus::Failed, $answer->fresh()->status);
        $this->assertSame(0, AiConversation::where('user_id', $owner->id)->where('id', '!=', $conversation->id)->count());
    }

    public function test_conversation_id_is_locked_against_tampering(): void
    {
        $owner = User::factory()->mentee()->create();
        $conversation = AiConversation::factory()->create(['user_id' => $owner->id]);

        $this->expectException(CannotUpdateLockedPropertyException::class);
        Livewire::actingAs(User::factory()->mentee()->create())->test(Chat::class)->set('conversationId', $conversation->id);
    }

    public function test_rename_and_delete_conversations(): void
    {
        $user = User::factory()->mentee()->create();
        $keep = AiConversation::factory()->create(['user_id' => $user->id]);
        $conversation = AiConversation::factory()->create(['user_id' => $user->id, 'title' => 'Old title']);
        AiMessage::factory()->count(2)->create(['ai_conversation_id' => $conversation->id]);

        Livewire::actingAs($user)->test(Chat::class, ['conversation' => $conversation])
            ->call('startRename', $conversation->id)
            ->set('title', '')->call('rename')->assertHasErrors('title')
            ->set('title', '  Arrays   in PHP ')->call('rename')->assertHasNoErrors();
        $this->assertSame('Arrays in PHP', $conversation->fresh()->title);

        Livewire::actingAs($user)->test(Chat::class, ['conversation' => $conversation])
            ->call('confirmDelete', $conversation->id)
            ->call('delete')
            ->assertRedirect(route('ai.index'));
        $this->assertModelMissing($conversation);
        $this->assertSame(0, AiMessage::where('ai_conversation_id', $conversation->id)->count());
        $this->assertModelExists($keep);
    }

    public function test_delete_all_removes_only_own_conversations(): void
    {
        $user = User::factory()->mentee()->create();
        AiConversation::factory()->count(3)->create(['user_id' => $user->id]);
        $foreign = AiConversation::factory()->create();

        Livewire::actingAs($user)->test(Chat::class)->call('deleteAll');

        $this->assertSame(0, AiConversation::where('user_id', $user->id)->count());
        $this->assertModelExists($foreign);
    }

    public function test_stop_and_retry_from_the_page(): void
    {
        Queue::fake();
        $answer = $this->queuedAnswer();
        $user = $answer->conversation->user;

        $page = Livewire::actingAs($user)->test(Chat::class, ['conversation' => $answer->conversation])->call('stop', $answer->id);
        $this->assertSame(AiMessageStatus::Cancelled, $answer->fresh()->status);

        $page->call('retry', $answer->id)->assertHasNoErrors();
        $this->assertSame(AiMessageStatus::Queued, $answer->fresh()->status);
        $this->assertSame(2, AiUsageLog::where('ai_message_id', $answer->id)->count());
        Queue::assertPushed(GenerateAiResponse::class, 1);

        // A second click while queued does nothing.
        $page->call('retry', $answer->id)->assertHasErrors('prompt');
        Queue::assertPushed(GenerateAiResponse::class, 1);
    }

    public function test_only_the_last_answer_can_be_retried(): void
    {
        Queue::fake();
        $user = User::factory()->mentee()->create();
        $conversation = AiConversation::factory()->create(['user_id' => $user->id]);
        $failed = AiMessage::factory()->assistant(AiMessageStatus::Failed)->create(['ai_conversation_id' => $conversation->id]);
        AiMessage::factory()->create(['ai_conversation_id' => $conversation->id]);

        Livewire::actingAs($user)->test(Chat::class, ['conversation' => $conversation])->call('retry', $failed->id)->assertHasErrors('prompt');
        Queue::assertNothingPushed();
    }

    public function test_one_pending_answer_per_user(): void
    {
        Queue::fake();
        $user = User::factory()->mentee()->create();

        $page = Livewire::actingAs($user)->test(Chat::class)->set('prompt', 'First')->call('send')->assertHasNoErrors();
        $page->set('prompt', 'Second')->call('send')->assertHasErrors('prompt');

        Livewire::actingAs($user)->test(Chat::class)->set('prompt', 'From another tab')->call('send')->assertHasErrors('prompt');
        Queue::assertPushed(GenerateAiResponse::class, 1);
    }

    public function test_daily_quota_is_enforced(): void
    {
        Queue::fake();
        app(SystemSettings::class)->update('ai', ['ai.daily_user_limit' => 2], null);
        $user = User::factory()->mentee()->create();
        AiUsageLog::create(['user_id' => $user->id, 'provider' => 'ollama', 'model' => 'm', 'status' => 'completed']);
        AiUsageLog::create(['user_id' => $user->id, 'provider' => 'ollama', 'model' => 'm', 'status' => 'failed']); // not counted
        (new AiUsageLog)->forceFill(['user_id' => $user->id, 'provider' => 'ollama', 'model' => 'm', 'status' => 'completed', 'created_at' => now()->subDay()])->save();

        Livewire::actingAs($user)->test(Chat::class)->assertDontSee(trans_choice(':count request left today|:count requests left today', 1, ['count' => 1]))
            ->set('prompt', 'Allowed')->call('send')->assertHasNoErrors();
        AiMessage::where('status', 'queued')->update(['status' => 'completed']);

        Livewire::actingAs($user)->test(Chat::class)->set('prompt', 'Over quota')->call('send')
            ->assertHasErrors(['prompt' => __('You have reached your daily limit of :count requests. It resets tomorrow.', ['count' => 2])]);

        // Other users keep their own quota.
        Livewire::actingAs(User::factory()->mentee()->create())->test(Chat::class)->set('prompt', 'Hi')->call('send')->assertHasNoErrors();
        Queue::assertPushed(GenerateAiResponse::class, 2);
    }

    public function test_requests_are_rate_limited_per_minute(): void
    {
        Queue::fake();
        config(['ai.limits.per_minute' => 2]);
        $user = User::factory()->mentee()->create();

        foreach (['one', 'two', 'three'] as $i => $prompt) {
            $page = Livewire::actingAs($user)->test(Chat::class)->set('prompt', $prompt)->call('send');
            AiMessage::where('status', 'queued')->update(['status' => 'completed']);
            $i < 2 ? $page->assertHasNoErrors() : $page->assertHasErrors('prompt');
        }

        Queue::assertPushed(GenerateAiResponse::class, 2);
    }

    public function test_prompts_are_validated(): void
    {
        Queue::fake();
        $user = User::factory()->mentee()->create();

        Livewire::actingAs($user)->test(Chat::class)->set('prompt', "   \n ")->call('send')->assertHasErrors('prompt');
        Livewire::actingAs($user)->test(Chat::class)->set('prompt', str_repeat('a', config('ai.limits.prompt_characters') + 1))->call('send')->assertHasErrors('prompt');

        // Unknown models fall back to the default model.
        Livewire::actingAs($user)->test(Chat::class)->set('prompt', 'Hi')->set('model', 'llama-uncensored')->call('send')->assertHasNoErrors();
        $this->assertSame('qwen3:1.7b', AiMessage::where('role', 'assistant')->sole()->model);
        Queue::assertPushed(GenerateAiResponse::class, 1);
    }

    public function test_pending_answer_is_polled_and_shows_queue_position(): void
    {
        $ahead = $this->queuedAnswer();
        AiMessage::whereKey($ahead->id)->update(['status' => 'generating']);
        $mine = $this->queuedAnswer();

        Livewire::actingAs($mine->conversation->user)->test(Chat::class, ['conversation' => $mine->conversation])
            ->assertSeeHtml('wire:poll.1s')
            ->assertSee(trans_choice('Waiting in queue — :count request ahead|Waiting in queue — :count requests ahead', 1, ['count' => 1]));

        AiMessage::whereKey($mine->id)->update(['status' => 'generating', 'content' => 'Partial **answer**']);
        Livewire::actingAs($mine->conversation->user)->test(Chat::class, ['conversation' => $mine->conversation])
            ->assertSeeHtml('<strong>answer</strong>')
            ->assertSeeHtml('ai-streaming');

        AiMessage::whereKey($mine->id)->update(['status' => 'completed']);
        Livewire::actingAs($mine->conversation->user)->test(Chat::class, ['conversation' => $mine->conversation])
            ->assertDontSeeHtml('wire:poll');
    }

    public function test_french_interface(): void
    {
        $user = User::factory()->mentee()->create(['locale' => 'fr']);

        $this->actingAs($user)->get(route('ai.index'))->assertOk()
            ->assertSee('Comment puis-je vous aider à apprendre aujourd’hui ?')
            ->assertSee('Nouvelle conversation');
    }
}
