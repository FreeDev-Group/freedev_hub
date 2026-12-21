<?php

namespace App\Actions\Communication;

use App\Models\Message;
use App\Models\MessageAttachment;
use App\Services\Communication\CommunicationSettings;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Daily retention: when a retention period is configured, messages older than it are deleted with
 * their files (reported messages still under review are kept until handled). Records a heartbeat
 * shown in System → Communication.
 */
class RunCommunicationMaintenance
{
    public const HEARTBEAT = 'communication:maintenance:last-run';

    public function __construct(protected CommunicationSettings $settings) {}

    /** @return array{messages: int, files: int} */
    public function handle(): array
    {
        $days = $this->settings->retentionDays();
        $deleted = ['messages' => 0, 'files' => 0];

        if ($days > 0) {
            Message::where('created_at', '<', now()->subDays($days))
                ->whereDoesntHave('reports', fn ($q) => $q->where('status', 'open'))
                ->select('id')->chunkById(500, function ($chunk) use (&$deleted) {
                    $ids = $chunk->pluck('id');
                    $files = MessageAttachment::whereIn('message_id', $ids)->get(['disk', 'path']);

                    DB::transaction(function () use ($ids) {
                        Message::whereIn('parent_id', $ids)->update(['parent_id' => null]);
                        Message::whereIn('id', $ids)->delete();
                    });

                    $files->each(fn ($f) => Storage::disk($f->disk)->delete($f->path));
                    $deleted['messages'] += $ids->count();
                    $deleted['files'] += $files->count();
                });
        }

        Cache::forever(self::HEARTBEAT, now()->toIso8601String());

        return $deleted;
    }
}
