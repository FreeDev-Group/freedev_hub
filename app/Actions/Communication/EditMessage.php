<?php

namespace App\Actions\Communication;

use App\Models\Message;
use App\Models\MessageMention;
use App\Models\User;
use App\Services\Communication\ChannelDirectory;
use App\Services\Communication\CommunicationSettings;
use App\Services\Communication\MessageRenderer;
use App\Services\Notifications\CommunicationNotifications;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;

/** Keeps the previous text in message_revisions; people newly mentioned are notified. */
class EditMessage
{
    public function __construct(
        protected CommunicationSettings $settings,
        protected ChannelDirectory $channels,
        protected MessageRenderer $renderer,
        protected CommunicationNotifications $notifications,
    ) {}

    public function handle(User $author, Message $message, string $body): Message
    {
        Gate::forUser($author)->authorize('update', $message);

        $body = trim(Validator::make(['body' => $body], ['body' => ['required', 'string', 'max:'.$this->settings->maxLength()]], [], ['body' => __('message')])->validate()['body']);

        if ($body === $message->body) {
            return $message;
        }

        $conversation = $message->conversation;
        $rendered = $this->renderer->render($body, $this->channels->audience($conversation)->reject(fn (User $u) => $u->is($author)));

        return DB::transaction(function () use ($author, $message, $body, $rendered) {
            $message->revisions()->create(['user_id' => $author->id, 'body' => $message->body, 'created_at' => now()]);
            $previous = $message->mentions()->pluck('user_id')->all();

            $message->forceFill([
                'body' => $body, 'html' => $rendered['html'], 'references' => $rendered['references'] ?: null, 'edited_at' => now(),
            ])->save();

            MessageMention::where('message_id', $message->id)->whereNotIn('user_id', $rendered['mentions'] ?: [0])->delete();
            $new = array_values(array_diff($rendered['mentions'], $previous));
            foreach ($new as $userId) {
                MessageMention::create(['message_id' => $message->id, 'user_id' => $userId]);
            }

            $this->notifications->mentioned($message, $author, $new);

            return $message;
        });
    }
}
