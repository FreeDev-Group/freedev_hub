<?php

namespace App\Actions\Communication;

use App\Models\Announcement;
use App\Models\AnnouncementRead;
use App\Models\User;
use Illuminate\Support\Facades\Gate;

class AcknowledgeAnnouncement
{
    /** Records that the user opened the announcements (read receipts for publishers). */
    public function markRead(User $user, iterable $announcements): void
    {
        foreach ($announcements as $announcement) {
            AnnouncementRead::firstOrCreate(['announcement_id' => $announcement->id, 'user_id' => $user->id], ['read_at' => now()]);
        }
    }

    public function handle(User $user, Announcement $announcement): void
    {
        Gate::forUser($user)->authorize('acknowledge', $announcement);

        $read = AnnouncementRead::firstOrCreate(['announcement_id' => $announcement->id, 'user_id' => $user->id], ['read_at' => now()]);
        if ($read->acknowledged_at === null) {
            $read->forceFill(['acknowledged_at' => now()])->save();
        }
    }
}
