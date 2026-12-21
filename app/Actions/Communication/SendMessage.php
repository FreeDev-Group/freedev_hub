<?php

namespace App\Actions\Communication;

use App\Models\Conversation;
use App\Models\ConversationParticipant;
use App\Models\Message;
use App\Models\MessageMention;
use App\Models\User;
use App\Services\Communication\ChannelDirectory;
use App\Services\Communication\CommunicationAccess;
use App\Services\Communication\CommunicationSettings;
use App\Services\Communication\MessageRenderer;
use App\Services\Communication\MessageSubjects;
use App\Services\Communication\Presence;
use App\Services\Notifications\CommunicationNotifications;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Posts a message: permission (CommunicationAccess::canPost), validation, rate limit and duplicate
 * protection, sanitized rendering, mentions of readers only, optional reply, optional platform
 * reference and attachments on the private disk. Notifications go out after commit.
 */
class SendMessage
{
    public function __construct(
        protected CommunicationAccess $access,
        protected CommunicationSettings $settings,
        protected ChannelDirectory $channels,
        protected MessageRenderer $renderer,
        protected MessageSubjects $subjects,
        protected Presence $presence,
        protected CommunicationNotifications $notifications,
    ) {}

    /**
     * @param  list<UploadedFile>  $files
     */
    public function handle(User $author, Conversation $conversation, string $body, ?int $replyTo = null, array $files = [], ?string $reference = null): Message
    {
        if (! $this->access->canPost($author, $conversation)) {
            throw new AuthorizationException(__('You cannot post in this conversation.'));
        }

        $maxFiles = $this->settings->attachmentMaxFiles();
        $data = Validator::make(['body' => $body, 'files' => $files], [
            'body' => [$files === [] ? 'required' : 'nullable', 'string', 'max:'.$this->settings->maxLength()],
            'files' => ['array', 'max:'.$maxFiles],
            'files.*' => ['file', 'max:'.$this->settings->attachmentMaxKb(), 'mimes:'.$this->settings->attachmentMimes()],
        ], [
            'files.max' => __('You can attach up to :max files.', ['max' => $maxFiles]),
        ], ['body' => __('message'), 'files.*' => __('file')])->validate();

        $body = trim((string) $data['body']);
        if ($body === '' && $files === []) {
            throw ValidationException::withMessages(['body' => __('Write a message or attach a file.')]);
        }

        $limiter = "messages:{$author->id}";
        if (RateLimiter::tooManyAttempts($limiter, (int) config('communication.rate_limits.messages_per_minute'))) {
            throw ValidationException::withMessages(['body' => __('You are sending messages too quickly. Wait a moment.')]);
        }

        if ($body !== '' && Message::where('conversation_id', $conversation->id)->where('user_id', $author->id)
            ->where('body', $body)->where('created_at', '>=', now()->subSeconds((int) config('communication.rate_limits.duplicate_seconds')))->exists()) {
            throw ValidationException::withMessages(['body' => __('This message was just sent.')]);
        }

        $parent = $replyTo ? Message::where('conversation_id', $conversation->id)->whereNull('deleted_at')->find($replyTo) : null;
        if ($replyTo && $parent === null) {
            throw ValidationException::withMessages(['body' => __('The message you are replying to is no longer available.')]);
        }

        $subject = $this->subjects->resolve($author, $reference);
        $rendered = $this->renderer->render($body, $this->channels->audience($conversation)->reject(fn (User $u) => $u->is($author)));

        RateLimiter::hit($limiter, 60);
        $stored = [];

        try {
            $message = DB::transaction(function () use ($author, $conversation, $body, $parent, $subject, $rendered, $files, &$stored) {
                $message = Message::create([
                    'conversation_id' => $conversation->id, 'user_id' => $author->id, 'parent_id' => $parent?->id,
                    'body' => $body, 'html' => $rendered['html'], 'references' => $rendered['references'] ?: null,
                    'subject_type' => $subject?->getMorphClass(), 'subject_id' => $subject?->getKey(),
                ]);

                foreach ($rendered['mentions'] as $userId) {
                    MessageMention::create(['message_id' => $message->id, 'user_id' => $userId]);
                }

                foreach ($files as $file) {
                    $path = $file->store("messages/{$conversation->id}", 'local');
                    $stored[] = $path;
                    $message->attachments()->create([
                        'user_id' => $author->id, 'disk' => 'local', 'path' => $path,
                        'original_name' => mb_substr($file->getClientOriginalName(), 0, 255),
                        'mime_type' => $file->getMimeType(), 'size' => $file->getSize(),
                    ]);
                }

                $conversation->forceFill(['last_message_at' => $message->created_at])->save();

                ConversationParticipant::updateOrCreate(
                    ['conversation_id' => $conversation->id, 'user_id' => $author->id],
                    ['last_read_message_id' => $message->id, 'last_read_at' => now()],
                );

                // A new direct message brings an archived conversation back for the recipient.
                if ($conversation->isDirect()) {
                    ConversationParticipant::where('conversation_id', $conversation->id)->where('user_id', '!=', $author->id)
                        ->whereNotNull('archived_at')->update(['archived_at' => null]);
                }

                $message->setRelation('conversation', $conversation)->setRelation('parent', $parent?->loadMissing('author'));
                $this->notifications->messageSent($message, $author, $rendered['mentions']);

                return $message;
            });
        } catch (Throwable $e) {
            foreach ($stored as $path) {
                Storage::disk('local')->delete($path);
            }

            throw $e;
        }

        $this->presence->stopTyping($conversation->id, $author->id);

        return $message;
    }
}
