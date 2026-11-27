<div>
    <x-ui.page-header :heading="__('System health')" :description="__('Measured states only. A state that cannot be determined is shown as unknown.')" :breadcrumbs="[__('System') => route('system.dashboard'), __('System health') => null]">
        <x-slot:actions>
            <flux:button variant="primary" icon="arrow-path" wire:click="run" wire:loading.attr="disabled">{{ __('Run checks') }}</flux:button>
        </x-slot:actions>
    </x-ui.page-header>

    <x-ui.panel :padded="false">
        <x-ui.table :caption="__('System health')" wire:loading.class="opacity-60">
            <x-slot:head>
                <x-ui.table.th>{{ __('Check') }}</x-ui.table.th>
                <x-ui.table.th>{{ __('Status') }}</x-ui.table.th>
                <x-ui.table.th>{{ __('Result') }}</x-ui.table.th>
                <x-ui.table.th align="end">{{ __('Checked') }}</x-ui.table.th>
            </x-slot:head>
            @foreach ($names as $key => $name)
                @php($check = $checks->get($key))
                <tr wire:key="check-{{ $key }}">
                    <x-ui.table.td class="font-medium text-zinc-900 dark:text-white">{{ $name }}</x-ui.table.td>
                    <x-ui.table.td><x-ui.badge :value="$check?->status ?? \App\Enums\HealthStatus::Unknown" /></x-ui.table.td>
                    <x-ui.table.td class="whitespace-normal text-zinc-600 dark:text-zinc-300">
                        {{ $check?->summary ?? __('Not checked yet.') }}
                        @if ($key === 'errors' && ! empty($check?->meta['recent']))
                            <ul class="mt-2 space-y-1 font-mono text-xs text-zinc-500">
                                @foreach ($check->meta['recent'] as $error)
                                    <li>{{ $error['at'] }} · {{ $error['level'] }} · {{ $error['message'] }}</li>
                                @endforeach
                            </ul>
                        @endif
                    </x-ui.table.td>
                    <x-ui.table.td align="end" class="text-zinc-500">{{ $check?->checked_at?->diffForHumans() ?? '—' }}</x-ui.table.td>
                </tr>
            @endforeach
        </x-ui.table>
    </x-ui.panel>
    <flux:text size="sm" class="mt-4">{{ __('Checks also run every five minutes when the scheduler is active (php artisan schedule:work or a cron entry for schedule:run).') }}</flux:text>
</div>
