<?php

namespace App\Livewire\System;

use App\Actions\Communication\RunCommunicationMaintenance;
use App\Actions\Communication\UpdateCommunicationSettings;
use App\Enums\Feature;
use App\Enums\ReportStatus;
use App\Livewire\Concerns\ConfirmsPassword;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\MessageAttachment;
use App\Models\MessageReport;
use App\Models\SystemSetting;
use App\Services\System\Features;
use App\Services\System\SystemSettings;
use Flux\Flux;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Livewire\Component;

/**
 * System → Communication (super administrators): technical limits and service health. Shows counts
 * only — never message content, participants or channel names.
 */
class Communication extends Component
{
    use ConfirmsPassword;

    public string $attachment_max_kb = '';

    public string $attachment_max_files = '';

    public string $retention_days = '';

    public string $edit_window_minutes = '';

    public bool $presence_enabled = true;

    public function mount(SystemSettings $settings): void
    {
        $this->authorize('manage', SystemSetting::class);
        $this->fillForm($settings);
    }

    protected function fillForm(SystemSettings $settings): void
    {
        $v = $settings->values('communication');
        $this->attachment_max_kb = (string) $v['communication.attachment_max_kb'];
        $this->attachment_max_files = (string) $v['communication.attachment_max_files'];
        $this->retention_days = (string) $v['communication.retention_days'];
        $this->edit_window_minutes = (string) $v['communication.edit_window_minutes'];
        $this->presence_enabled = (bool) $v['communication.presence_enabled'];
    }

    public function save(UpdateCommunicationSettings $action, SystemSettings $settings): void
    {
        $this->authorize('manage', SystemSetting::class);
        if (! $this->passwordConfirmed()) {
            return;
        }
        $this->resetErrorBag();

        $action->handle(Auth::user(), [
            'communication.attachment_max_kb' => $this->attachment_max_kb,
            'communication.attachment_max_files' => $this->attachment_max_files,
            'communication.retention_days' => $this->retention_days,
            'communication.edit_window_minutes' => $this->edit_window_minutes,
            'communication.presence_enabled' => $this->presence_enabled,
        ]);

        $this->fillForm($settings);
        Flux::toast(__('Communication settings saved.'), variant: 'success');
    }

    public function render(Features $features): View
    {
        $driver = (string) config('broadcasting.default', 'null');

        return view('livewire.system.communication', [
            'enabled' => $features->enabled(Feature::Communication),
            'stats' => [
                'conversations' => Conversation::count(),
                'messages_24h' => Message::where('created_at', '>=', now()->subDay())->count(),
                'attachments' => MessageAttachment::count(),
                'attachment_bytes' => (int) MessageAttachment::sum('size'),
                'open_reports' => MessageReport::where('status', ReportStatus::Open->value)->count(),
                'pending_jobs' => rescue(fn () => DB::table('jobs')->count(), null, false),
                'failed_jobs_24h' => rescue(fn () => DB::table('failed_jobs')->where('failed_at', '>=', now()->subDay())->count(), null, false),
            ],
            'delivery' => [
                'mode' => __('Polling (no broadcasting server)'),
                'thread' => (int) config('communication.realtime.thread_poll_seconds'),
                'sidebar' => (int) config('communication.realtime.sidebar_poll_seconds'),
                'broadcast_driver' => $driver === '' ? 'null' : $driver,
            ],
            'lastMaintenance' => Cache::get(RunCommunicationMaintenance::HEARTBEAT),
        ])->title(__('Communication'));
    }
}
