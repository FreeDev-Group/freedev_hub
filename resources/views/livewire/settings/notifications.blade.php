<x-settings-layout :heading="__('Notifications')" :description="__('Choose how you are told about activity that concerns you.')">
    @if ($types === [])
        <flux:text>{{ __('There are no workflow notifications for your role.') }}</flux:text>
    @else
        <form wire:submit="save" class="flex flex-col gap-5">
            <x-ui.table :caption="__('Notification preferences')" class="-mx-5">
                <x-slot:head>
                    <x-ui.table.th>{{ __('Event') }}</x-ui.table.th>
                    <x-ui.table.th align="end">{{ __('In-app') }}</x-ui.table.th>
                    <x-ui.table.th align="end">{{ __('E-mail') }}</x-ui.table.th>
                </x-slot:head>
                @foreach ($groups as $group)
                    <tr wire:key="pref-group-{{ $group['category']->value }}">
                        <th scope="colgroup" colspan="3" class="bg-zinc-50 px-5 py-2 text-start text-xs font-medium uppercase tracking-wide text-zinc-500 dark:bg-zinc-800/50 dark:text-zinc-400">
                            {{ $group['category']->label() }}
                        </th>
                    </tr>
                    @foreach ($group['types'] as $type)
                        <tr wire:key="pref-{{ $type->value }}">
                            <x-ui.table.td class="!whitespace-normal">
                                <div class="font-medium text-zinc-900 dark:text-white">{{ $type->label() }}</div>
                                <div class="text-xs text-zinc-500 dark:text-zinc-400">{{ $type->description() }}</div>
                            </x-ui.table.td>
                            <x-ui.table.td align="end">
                                @if (in_array('database', $type->channels(), true))
                                    <flux:checkbox wire:model="preferences.{{ $type->value }}.database" :aria-label="__(':event in-app', ['event' => $type->label()])" />
                                @else
                                    <span class="text-xs text-zinc-400" aria-label="{{ __('Not available in-app') }}">—</span>
                                @endif
                            </x-ui.table.td>
                            <x-ui.table.td align="end">
                                <flux:checkbox wire:model="preferences.{{ $type->value }}.mail" :aria-label="__(':event by e-mail', ['event' => $type->label()])" />
                            </x-ui.table.td>
                        </tr>
                    @endforeach
                @endforeach
            </x-ui.table>

            <flux:text size="sm">{{ __('E-mails are sent through the mail server configured by your administrators. Account invitations, activation and security e-mails are always sent and do not depend on these preferences.') }}</flux:text>

            <div class="flex items-center gap-4">
                <flux:button variant="primary" type="submit">{{ __('Save preferences') }}</flux:button>
                <x-ui.action-message on="preferences-updated" />
            </div>
        </form>
    @endif
</x-settings-layout>
