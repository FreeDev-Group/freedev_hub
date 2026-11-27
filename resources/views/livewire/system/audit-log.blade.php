<div>
    <x-ui.page-header :heading="__('Audit log')" :description="__('Sensitive administrative actions and configuration changes. Secrets are never recorded.')" :breadcrumbs="[__('System') => route('system.dashboard'), __('Audit log') => null]" />

    <x-ui.panel :padded="false">
        <x-ui.toolbar>
            <flux:input wire:model.live.debounce.300ms="search" icon="magnifying-glass" :placeholder="__('Search action or user')" class="sm:max-w-xs" :aria-label="__('Search')" clearable />
            <flux:select wire:model.live="area" class="sm:max-w-44" :aria-label="__('Area')">
                <flux:select.option value="">{{ __('All areas') }}</flux:select.option>
                @foreach ($areas as $option)
                    <flux:select.option :value="$option">{{ $option }}</flux:select.option>
                @endforeach
            </flux:select>
            <flux:input wire:model.live="from" type="date" class="sm:max-w-40" :aria-label="__('From')" />
            <flux:input wire:model.live="to" type="date" class="sm:max-w-40" :aria-label="__('To')" />
        </x-ui.toolbar>

        @if ($entries->isEmpty())
            <x-ui.empty-state icon="shield-check" :heading="__('No audit entries')" :description="__('Sensitive actions will be recorded here.')" />
        @else
            <x-ui.table :caption="__('Audit log')" wire:loading.class="opacity-60">
                <x-slot:head>
                    <x-ui.table.th>{{ __('Date') }}</x-ui.table.th>
                    <x-ui.table.th>{{ __('User') }}</x-ui.table.th>
                    <x-ui.table.th>{{ __('Action') }}</x-ui.table.th>
                    <x-ui.table.th>{{ __('Details') }}</x-ui.table.th>
                    <x-ui.table.th>{{ __('IP address') }}</x-ui.table.th>
                </x-slot:head>
                @foreach ($entries as $entry)
                    <tr wire:key="audit-{{ $entry->id }}">
                        <x-ui.table.td class="whitespace-nowrap text-zinc-500">{{ $entry->created_at->isoFormat('lll') }}</x-ui.table.td>
                        <x-ui.table.td>{{ $entry->user?->name ?? __('System') }}</x-ui.table.td>
                        <x-ui.table.td><code class="text-xs">{{ $entry->action }}</code></x-ui.table.td>
                        <x-ui.table.td class="whitespace-normal">
                            @if ($entry->properties)
                                <code class="block max-w-md truncate text-xs text-zinc-500" title="{{ json_encode($entry->properties, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) }}">{{ json_encode($entry->properties, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) }}</code>
                            @else
                                <span class="text-zinc-400">—</span>
                            @endif
                        </x-ui.table.td>
                        <x-ui.table.td class="tabular-nums text-zinc-500">{{ $entry->ip_address ?? '—' }}</x-ui.table.td>
                    </tr>
                @endforeach
            </x-ui.table>
            <x-ui.pagination :paginator="$entries" />
        @endif
    </x-ui.panel>
</div>
