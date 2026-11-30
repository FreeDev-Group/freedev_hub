<?php

namespace App\Services\System;

use App\Enums\HealthStatus;
use App\Enums\SyncStatus;
use App\Models\IntegrationSetting;
use App\Models\Repository;
use App\Models\SystemHealthCheck;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Spatie\Backup\BackupServiceProvider;
use Throwable;

/**
 * Real platform checks. A state that cannot be determined is reported as Unknown.
 */
class HealthMonitor
{
    public const HEARTBEAT_KEY = 'system.scheduler_heartbeat';

    public const CHECKS = ['database', 'queue', 'scheduler', 'storage', 'integrations', 'errors', 'backup', 'version'];

    /**
     * Runs every check and stores the results.
     *
     * @return array<string, array{status: HealthStatus, summary: string, meta: array<string, mixed>}>
     */
    public function run(): array
    {
        $results = [];

        foreach (self::CHECKS as $check) {
            try {
                $results[$check] = $this->{$check}();
            } catch (Throwable $e) {
                $results[$check] = $this->result(HealthStatus::Failing, __('Check failed: :error', ['error' => class_basename($e)]));
            }

            try {
                SystemHealthCheck::create(['check' => $check, 'status' => $results[$check]['status'], 'summary' => mb_substr($results[$check]['summary'], 0, 255), 'meta' => $results[$check]['meta'] ?: null, 'checked_at' => now()]);
            } catch (Throwable) {
                // Database unavailable: results are still returned to the caller.
            }
        }

        rescue(fn () => SystemHealthCheck::where('checked_at', '<', now()->subDays(config('system.health_history_days')))->delete(), report: false);

        return $results;
    }

    /**
     * Latest stored result per check.
     *
     * @return Collection<string, SystemHealthCheck>
     */
    public function latest()
    {
        $ids = SystemHealthCheck::selectRaw('max(id)')->whereIn('check', self::CHECKS)->groupBy('check');

        return SystemHealthCheck::whereIn('id', $ids)->get()->keyBy('check');
    }

    public static function beat(): void
    {
        Cache::forever(self::HEARTBEAT_KEY, now()->getTimestamp());
    }

    protected function database(): array
    {
        $start = microtime(true);
        DB::select('select 1');
        $ms = (int) round((microtime(true) - $start) * 1000);

        return $this->result(HealthStatus::Ok, __('Connected (:driver, :ms ms).', ['driver' => DB::connection()->getDriverName(), 'ms' => $ms]), ['latency_ms' => $ms]);
    }

    protected function queue(): array
    {
        $driver = config('queue.connections.'.config('queue.default').'.driver');
        $failed = Schema::hasTable('failed_jobs') ? DB::table('failed_jobs')->count() : null;
        $pending = $driver === 'database' && Schema::hasTable('jobs') ? DB::table('jobs')->count() : null;
        $meta = ['driver' => $driver, 'pending' => $pending, 'failed' => $failed];

        if ($driver === 'sync') {
            return $this->result(HealthStatus::Warning, __('Jobs run synchronously (no worker).'), $meta);
        }

        if ($failed === null) {
            return $this->result(HealthStatus::Unknown, __('Failed jobs are not tracked.'), $meta);
        }

        $summary = $pending === null
            ? __(':failed failed jobs (:driver driver).', ['failed' => $failed, 'driver' => $driver])
            : __(':pending pending, :failed failed jobs.', ['pending' => $pending, 'failed' => $failed]);

        return $this->result($failed > 0 ? HealthStatus::Warning : HealthStatus::Ok, $summary, $meta);
    }

    protected function scheduler(): array
    {
        $beat = Cache::get(self::HEARTBEAT_KEY);

        if (! $beat) {
            return $this->result(HealthStatus::Unknown, __('No heartbeat received. Is the scheduler running (schedule:run)?'));
        }

        $minutes = (int) floor((now()->getTimestamp() - $beat) / 60);
        $stale = $minutes > config('system.heartbeat_stale_minutes');

        return $this->result($stale ? HealthStatus::Failing : HealthStatus::Ok, __('Last heartbeat :minutes min ago.', ['minutes' => $minutes]), ['last_beat' => $beat]);
    }

    protected function storage(): array
    {
        $free = @disk_free_space(storage_path());
        $total = @disk_total_space(storage_path());

        if (! $free || ! $total) {
            return $this->result(HealthStatus::Unknown, __('Disk usage is not available on this server.'));
        }

        $freePercent = round($free / $total * 100, 1);
        $status = match (true) {
            $freePercent < 2 => HealthStatus::Failing,
            $freePercent < 10 => HealthStatus::Warning,
            default => HealthStatus::Ok,
        };

        return $this->result($status, __(':free GB free of :total GB (:percent% free).', [
            'free' => round($free / 1073741824, 1), 'total' => round($total / 1073741824, 1), 'percent' => $freePercent,
        ]), ['free_bytes' => $free, 'total_bytes' => $total]);
    }

    protected function integrations(): array
    {
        $enabled = IntegrationSetting::where('enabled', true)->get(['provider', 'status']);

        if ($enabled->isEmpty()) {
            return $this->result(HealthStatus::Unknown, __('No integration enabled.'));
        }

        $statuses = $enabled->pluck('status');
        $status = match (true) {
            $statuses->contains(HealthStatus::Failing) => HealthStatus::Failing,
            $statuses->contains(HealthStatus::Unknown) => HealthStatus::Warning,
            default => HealthStatus::Ok,
        };

        $summary = $enabled->map(fn ($i) => $i->provider.': '.$i->status->label())->join(', ');

        // Repositories whose latest GitHub synchronization failed.
        if ($enabled->contains('provider', 'github')) {
            $failed = Repository::where('sync_status', SyncStatus::Failed)->count();
            if ($failed > 0) {
                $status = $status === HealthStatus::Failing ? $status : HealthStatus::Warning;
                $summary .= ' · '.trans_choice(':count repository failed to synchronize|:count repositories failed to synchronize', $failed);
            }
        }

        return $this->result($status, $summary);
    }

    /**
     * Error entries of the last 24 hours in the application log, sanitized.
     */
    protected function errors(): array
    {
        $file = collect(File::glob(storage_path('logs/laravel*.log')))->sortByDesc(fn ($f) => filemtime($f))->first();

        if (! $file) {
            return $this->result(HealthStatus::Unknown, __('No application log file found.'));
        }

        $size = filesize($file);
        $handle = fopen($file, 'r');
        fseek($handle, max(0, $size - 262144));
        $content = (string) stream_get_contents($handle);
        fclose($handle);

        preg_match_all('/^\[(\d{4}-\d{2}-\d{2}[ T]\d{2}:\d{2}:\d{2})[^\]]*\] \w+\.(ERROR|CRITICAL|ALERT|EMERGENCY): (.*)$/m', $content, $matches, PREG_SET_ORDER);

        $since = now()->subDay();
        $recent = collect($matches)
            ->filter(fn ($m) => rescue(fn () => Carbon::parse($m[1])->gte($since), false, false))
            ->map(fn ($m) => ['at' => $m[1], 'level' => $m[2], 'message' => self::sanitize($m[3])])
            ->values();

        return $this->result(
            $recent->isEmpty() ? HealthStatus::Ok : HealthStatus::Warning,
            trans_choice(':count error in the last 24 hours.|:count errors in the last 24 hours.', $recent->count()),
            ['recent' => $recent->take(-5)->reverse()->values()->all()],
        );
    }

    protected function backup(): array
    {
        $path = (string) config('system.backup_status_path');

        if ($path !== '' && is_file($path)) {
            return $this->backupFromStatusFile($path);
        }

        if (! class_exists(BackupServiceProvider::class)) {
            return $this->result(HealthStatus::Unknown, __('No backup tool is installed. Configure backups on the server.'));
        }

        return $this->result(HealthStatus::Unknown, __('Backup tool detected; status reporting is not configured.'));
    }

    /**
     * Reads the status written by deploy/backup.sh: {"status": "ok|failed", "finished_at": ISO-8601, "type": "..."}.
     */
    private function backupFromStatusFile(string $path): array
    {
        $data = json_decode((string) file_get_contents($path), true);
        $finishedAt = is_array($data) && is_string($data['finished_at'] ?? null)
            ? rescue(fn () => Carbon::parse($data['finished_at']), null, false)
            : null;

        if ($finishedAt === null || ! in_array($data['status'] ?? null, ['ok', 'failed'], true)) {
            return $this->result(HealthStatus::Unknown, __('The backup status file is unreadable.'));
        }

        $meta = ['finished_at' => $finishedAt->toIso8601String(), 'type' => (string) ($data['type'] ?? '')];

        if ($data['status'] === 'failed') {
            return $this->result(HealthStatus::Failing, __('The last backup failed (:date).', ['date' => $finishedAt->diffForHumans()]), $meta);
        }

        if ($finishedAt->lt(now()->subHours((int) config('system.backup_max_age_hours', 26)))) {
            return $this->result(HealthStatus::Warning, __('Last successful backup :date.', ['date' => $finishedAt->diffForHumans()]), $meta);
        }

        return $this->result(HealthStatus::Ok, __('Last successful backup :date.', ['date' => $finishedAt->diffForHumans()]), $meta);
    }

    protected function version(): array
    {
        return $this->result(HealthStatus::Ok, __('Version :version · Laravel :laravel · PHP :php', [
            'version' => config('system.version') ?: __('not set'),
            'laravel' => app()->version(),
            'php' => PHP_VERSION,
        ]));
    }

    /**
     * Keeps the exception class and first message line; strips paths, quotes, emails and secrets.
     */
    public static function sanitize(string $message): string
    {
        $message = preg_replace('/ \{.*$/', '', $message);                                  // context JSON
        $message = preg_replace('#(/[\w.\-]+){2,}#', '[path]', (string) $message);          // file paths
        $message = preg_replace('/[\w.+-]+@[\w-]+\.[\w.]+/', '[email]', (string) $message); // emails
        $message = preg_replace('/(password|secret|token|key)\S*\s*[=:]\s*\S+/i', '$1=[redacted]', (string) $message);
        $message = preg_replace('/\'[^\']{6,}\'|"[^"]{6,}"/', '[value]', (string) $message);   // quoted values (SQL bindings)

        return mb_substr(trim((string) $message), 0, 200);
    }

    /**
     * @param  array<string, mixed>  $meta
     * @return array{status: HealthStatus, summary: string, meta: array<string, mixed>}
     */
    private function result(HealthStatus $status, string $summary, array $meta = []): array
    {
        return compact('status', 'summary', 'meta');
    }
}
