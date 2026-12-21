<div>
    <x-ui.page-header :heading="__('Communication')" :description="__('Technical limits and service status of messages and channels. This page never shows message content.')"
        :breadcrumbs="[__('System') => route('system.dashboard'), __('Communication') => null]" />

    <div class="grid max-w-5xl gap-6 lg:grid-cols-5">
        <form wire:submit="save" class="space-y-6 lg:col-span-3">
            <x-ui.panel :heading="__('Attachments')">
                <div class="grid gap-5 sm:grid-cols-2">
                    <flux:input type="number" min="100" max="12288" wire:model="attachment_max_kb" :label="__('Maximum file size (KB)')" :description="__('Up to 12,288 KB (upload limit).')" />
                    <flux:input type="number" min="0" max="10" wire:model="attachment_max_files" :label="__('Files per message')" :description="__('0 disables attachments.')" />
                </div>
            </x-ui.panel>
            <x-ui.panel :heading="__('Messages')">
                <div class="grid gap-5 sm:grid-cols-2">
                    <flux:input type="number" min="0" max="3650" wire:model="retention_days" :label="__('Retention (days)')" :description="__('Older messages and their files are deleted every night. 0 keeps messages.')" />
                    <flux:input type="number" min="0" max="10080" wire:model="edit_window_minutes" :label="__('Edit window (minutes)')" :description="__('How long authors can edit a message. 0 = no limit.')" />
                </div>
                <flux:switch wire:model="presence_enabled" :label="__('Show online presence')" :description="__('Shows when the other person of a direct conversation is online.')" class="mt-5" />
            </x-ui.panel>
            <div class="flex items-center gap-3">
                <flux:button type="submit" variant="primary">{{ __('Save settings') }}</flux:button>
                <flux:text size="sm">{{ __('Changes are recorded in the audit log.') }}</flux:text>
            </div>
        </form>

        <div class="space-y-6 lg:col-span-2">
            <x-ui.panel :heading="__('Service status')">
                <dl class="space-y-3 text-sm">
                    <div class="flex justify-between gap-4"><dt class="text-zinc-500">{{ __('Module') }}</dt><dd>{{ $enabled ? __('Enabled') : __('Disabled in Feature management') }}</dd></div>
                    <div class="flex justify-between gap-4"><dt class="text-zinc-500">{{ __('Delivery') }}</dt><dd class="text-end">{{ $delivery['mode'] }}</dd></div>
                    <div class="flex justify-between gap-4"><dt class="text-zinc-500">{{ __('Refresh interval') }}</dt><dd>{{ __(':thread s (open conversation), :sidebar s (list)', ['thread' => $delivery['thread'], 'sidebar' => $delivery['sidebar']]) }}</dd></div>
                    <div class="flex justify-between gap-4"><dt class="text-zinc-500">{{ __('Broadcast driver') }}</dt><dd><code>{{ $delivery['broadcast_driver'] }}</code></dd></div>
                    <div class="flex justify-between gap-4"><dt class="text-zinc-500">{{ __('Queued jobs') }}</dt><dd>{{ $stats['pending_jobs'] ?? __('Unknown') }}</dd></div>
                    <div class="flex justify-between gap-4"><dt class="text-zinc-500">{{ __('Failed jobs (24 h)') }}</dt><dd>{{ $stats['failed_jobs_24h'] ?? __('Unknown') }}</dd></div>
                    <div class="flex justify-between gap-4"><dt class="text-zinc-500">{{ __('Last retention run') }}</dt><dd>{{ $lastMaintenance ? \Illuminate\Support\Carbon::parse($lastMaintenance)->diffForHumans() : __('Never') }}</dd></div>
                </dl>
            </x-ui.panel>
            <x-ui.panel :heading="__('Usage')">
                <dl class="space-y-3 text-sm">
                    <div class="flex justify-between gap-4"><dt class="text-zinc-500">{{ __('Conversations and channels') }}</dt><dd>{{ $stats['conversations'] }}</dd></div>
                    <div class="flex justify-between gap-4"><dt class="text-zinc-500">{{ __('Messages (24 h)') }}</dt><dd>{{ $stats['messages_24h'] }}</dd></div>
                    <div class="flex justify-between gap-4"><dt class="text-zinc-500">{{ __('Attachments') }}</dt><dd>{{ $stats['attachments'] }} · {{ number_format($stats['attachment_bytes'] / 1048576, 1) }} MB</dd></div>
                    <div class="flex justify-between gap-4"><dt class="text-zinc-500">{{ __('Open reports') }}</dt><dd>{{ $stats['open_reports'] }}</dd></div>
                </dl>
            </x-ui.panel>
        </div>
    </div>
</div>
