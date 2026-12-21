<?php

namespace App\Notifications;

use App\Enums\NotificationType;
use App\Mail\Design\TransactionalEmails;
use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\Relation;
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
        /** Email only: information card rows (label => value), already translated. */
        public array $details = [],
        /** Email only: status indicator {label, tone}. */
        public ?array $status = null,
        /** Shown as "Action required" in the notification center. */
        public bool $actionRequired = false,
    ) {
        $this->afterCommit();
    }

    /**
     * @return list<string>
     */
    public function via(User $notifiable): array
    {
        $offered = $this->kind->channels();

        return array_values(array_filter([
            in_array('database', $offered, true) && $notifiable->wantsNotification($this->kind, 'database') ? 'database' : null,
            in_array('mail', $offered, true) && $notifiable->wantsNotification($this->kind, 'mail') ? 'mail' : null,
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
     * @return array<string, string|bool|null>
     */
    public function toArray(User $notifiable): array
    {
        return [
            'kind' => $this->kind->value,
            'category' => $this->kind->category()->value,
            'action_required' => $this->actionRequired,
            'title' => $this->title,
            'body' => $this->body,
            'url' => $this->url,
            'subject' => $this->subject,
        ];
    }

    /**
     * Restricts a notifications query to those flagged "action required". Matches the stored
     * JSON text (json_encode, no spaces) instead of a JSON boolean comparison, which differs
     * between SQLite, MySQL and MariaDB (where JSON_EXTRACT returns the string "true").
     *
     * @template TQuery of Builder|Relation
     *
     * @param  TQuery  $query
     * @return TQuery
     */
    public static function whereActionRequired(Builder|Relation $query): Builder|Relation
    {
        return $query->where('data', 'like', '%"action_required":true%');
    }

    public function toMail(User $notifiable): MailMessage
    {
        // Rendered in the recipient's language (User::preferredLocale()) by the email design system.
        return TransactionalEmails::workflow($notifiable, $this->kind, $this->title, $this->body, $this->url, $this->details, $this->status)
            ->toMailMessage();
    }
}
