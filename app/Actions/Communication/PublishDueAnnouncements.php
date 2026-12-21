<?php

namespace App\Actions\Communication;

use App\Models\Announcement;
use App\Services\Communication\AnnouncementAudiences;
use App\Services\Notifications\CommunicationNotifications;

/**
 * Marks due announcements as published and notifies their audience when the priority calls for it.
 * Idempotent: `notified_at` is claimed with a conditional update, and Notifier keys deduplicate.
 */
class PublishDueAnnouncements
{
    public function __construct(protected CommunicationNotifications $notifications, protected AnnouncementAudiences $audiences) {}

    public function handle(): int
    {
        $count = 0;

        Announcement::live()->whereNull('notified_at')->with(['author', 'targets'])->orderBy('id')->each(function (Announcement $announcement) use (&$count) {
            $claimed = Announcement::whereKey($announcement->id)->whereNull('notified_at')->update(['notified_at' => now()]);

            if ($claimed && $announcement->priority->notifies()) {
                $this->notifications->announcementPublished($announcement, $this->audiences);
                $count++;
            }
        });

        return $count;
    }
}
