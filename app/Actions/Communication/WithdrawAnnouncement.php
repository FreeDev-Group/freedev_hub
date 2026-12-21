<?php

namespace App\Actions\Communication;

use App\Models\Announcement;
use App\Models\User;
use App\Services\System\AuditLogger;
use Illuminate\Support\Facades\Gate;

/** Hides an announcement from its audience; the record and its acknowledgements are kept. */
class WithdrawAnnouncement
{
    public function __construct(protected AuditLogger $audit) {}

    public function handle(User $actor, Announcement $announcement): void
    {
        Gate::forUser($actor)->authorize('update', $announcement);

        $announcement->forceFill(['withdrawn_at' => now(), 'is_pinned' => false])->save();
        $this->audit->record('announcement.withdrawn', $announcement, ['title' => $announcement->title], $actor);
    }
}
