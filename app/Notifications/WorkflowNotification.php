<?php

namespace App\Notifications;

use App\Enums\NotificationType;
use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * In-app (database, stored immediately) and optional e-mail (queued)
 * notification about a workflow event, linking to the related record.
 */
class WorkflowNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public NotificationType $kind,
        public string $title,
        public string $body,
        public string $url,
        public ?string $subject = null,
    ) {
        $this->afterCommit();
    }

    /**
     * @return list<string>
     */
    public function via(User $notifiable): array
    {
        return array_values(array_filter([
            $notifiable->wantsNotification($this->kind, 'database') ? 'database' : null,
            $notifiable->wantsNotification($this->kind, 'mail') ? 'mail' : null,
        ]));
    }

    /**
     * In-app notifications appear at once; e-mail goes through the queue.
     *
     * @return array<string, string>
     */
    public function viaConnections(): array
    {
        return ['database' => 'sync'];
    }

    /**
     * @return array<string, ?string>
     */
    public function toArray(User $notifiable): array
    {
        return [
            'kind' => $this->kind->value,
            'title' => $this->title,
            'body' => $this->body,
            'url' => $this->url,
            'subject' => $this->subject,
        ];
    }

    public function toMail(User $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject($this->title)
            ->greeting(__('Hello :name,', ['name' => $notifiable->name]))
            ->line($this->body)
            ->action(__('Open in :app', ['app' => config('app.name')]), $this->url)
            ->line(__('You can change which e-mails you receive in Settings → Notifications.'));
    }
}
