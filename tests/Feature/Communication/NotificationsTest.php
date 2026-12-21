<?php

namespace Tests\Feature\Communication;

use App\Actions\Communication\SendMessageDigests;
use App\Actions\Communication\UpdateConversationState;
use App\Enums\NotificationType;
use App\Enums\ProjectRole;
use App\Models\User;
use App\Notifications\WorkflowNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class NotificationsTest extends TestCase
{
    use CommunicationTestHelpers, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpPeople();
        $this->mentee->update(['username' => 'mia']);
    }

    private function received(User $user, NotificationType $type): int
    {
        return collect($this->kinds($user))->filter(fn ($k) => $k === $type->value)->count();
    }

    public function test_direct_messages_notify_once_per_unread_streak(): void
    {
        $conversation = $this->direct($this->mentor, $this->mentee);
        $this->send($this->mentor, $conversation, 'One');
        $this->send($this->mentor, $conversation, 'Two');
        $this->send($this->mentor, $conversation, 'Three');

        $this->assertSame(1, $this->received($this->mentee, NotificationType::DirectMessage));
        $this->assertSame(0, $this->received($this->mentor, NotificationType::DirectMessage), 'the author is not notified');

        app(UpdateConversationState::class)->markRead($this->mentee, $conversation);
        $this->send($this->mentor, $conversation, 'Four');
        $this->assertSame(2, $this->received($this->mentee, NotificationType::DirectMessage));
    }

    public function test_muted_conversations_only_notify_mentions(): void
    {
        $conversation = $this->direct($this->mentor, $this->mentee);
        app(UpdateConversationState::class)->toggle($this->mentee, $conversation, 'mute');

        $this->send($this->mentor, $conversation, 'Quiet');
        $this->assertSame(0, $this->received($this->mentee, NotificationType::DirectMessage));

        $this->send($this->mentor, $conversation, '@mia please answer');
        $this->assertSame(1, $this->received($this->mentee, NotificationType::MessageMention));
    }

    public function test_channel_messages_notify_only_mentioned_people_and_reply_targets(): void
    {
        $peer = User::factory()->mentee()->create(['username' => 'peer']);
        $project = $this->project([[$this->mentor, ProjectRole::Lead], [$this->mentee, ProjectRole::Member], [$peer, ProjectRole::Member]]);
        $general = $this->projectChannel($project);

        $question = $this->send($this->mentee, $general, 'How do I run the tests?');
        $this->assertSame([], array_values(array_filter($this->kinds($this->mentor), fn ($k) => str_starts_with($k, 'message') || $k === 'direct_message')));

        $this->send($this->mentor, $general, 'Use composer test. cc @peer', ['reply' => $question->id]);
        $this->assertSame(1, $this->received($this->mentee, NotificationType::MessageReply));
        $this->assertSame(1, $this->received($peer, NotificationType::MessageMention));
        $this->assertSame(0, $this->received($peer, NotificationType::MessageReply));
    }

    public function test_mentioned_outsiders_are_never_notified(): void
    {
        $outsider = User::factory()->mentee()->create(['username' => 'eve']);
        $conversation = $this->direct($this->mentor, $this->mentee);

        $this->send($this->mentor, $conversation, 'Hi @eve');

        $this->assertSame([], $this->kinds($outsider));
    }

    public function test_preferences_are_respected(): void
    {
        $this->mentee->forceFill(['notification_preferences' => [NotificationType::DirectMessage->value => ['database' => false, 'mail' => false]]])->save();
        $conversation = $this->direct($this->mentor, $this->mentee);

        $this->send($this->mentor, $conversation, 'Hello');

        $this->assertSame(0, $this->received($this->mentee, NotificationType::DirectMessage));
    }

    public function test_digest_is_opt_in_email_only_and_contains_no_content(): void
    {
        $conversation = $this->direct($this->mentor, $this->mentee);
        $this->send($this->mentor, $conversation, 'Confidential detail');
        Notification::fake();

        $this->assertSame(0, app(SendMessageDigests::class)->handle(), 'nobody opted in');

        $this->mentee->forceFill(['notification_preferences' => [NotificationType::MessageDigest->value => ['database' => true, 'mail' => true]]])->save();
        $this->assertSame(1, app(SendMessageDigests::class)->handle());
        $this->assertSame(1, app(SendMessageDigests::class)->handle(), 'checked again');

        Notification::assertSentToTimes($this->mentee, WorkflowNotification::class, 1); // once per day (event key)
        Notification::assertSentTo($this->mentee, WorkflowNotification::class, function (WorkflowNotification $n) {
            $this->assertSame(['mail'], $n->via($this->mentee), 'never stored in-app');
            $this->assertStringNotContainsString('Confidential detail', $n->title.$n->body.json_encode($n->details));

            return $n->kind === NotificationType::MessageDigest;
        });
    }
}
