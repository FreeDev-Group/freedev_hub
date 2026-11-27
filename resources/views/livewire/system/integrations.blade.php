<div>
    <x-ui.page-header :heading="__('Integrations')" :description="__('External services, credentials and connection status. The platform works without any integration.')" :breadcrumbs="[__('System') => route('system.dashboard'), __('Integrations') => null]" />

    <div class="grid gap-6 lg:grid-cols-2">
        @foreach ($definitions as $provider => $definition)
            @php($setting = $settings->get($provider))
            <x-ui.panel wire:key="integration-{{ $provider }}" :heading="$definition['label']" :description="$definition['description']">
                <x-slot:actions>
                    <flux:badge size="sm" :color="$setting?->enabled ? 'green' : 'zinc'">{{ $setting?->enabled ? __('Enabled') : __('Disabled') }}</flux:badge>
                </x-slot:actions>

                <dl class="grid grid-cols-2 gap-4 text-sm">
                    <div>
                        <dt class="text-xs text-zinc-500">{{ __('Status') }}</dt>
                        <dd class="mt-1"><x-ui.badge :value="$setting?->status ?? \App\Enums\HealthStatus::Unknown" /></dd>
                    </div>
                    <div>
                        <dt class="text-xs text-zinc-500">{{ __('Last check') }}</dt>
                        <dd class="mt-1">{{ $setting?->last_checked_at?->diffForHumans() ?? __('Never') }}</dd>
                    </div>
                    @foreach ($definition['fields'] as $key => $field)
                        <div>
                            <dt class="text-xs text-zinc-500">{{ $field['label'] }}</dt>
                            <dd class="mt-1 truncate">
                                @if ($field['secret'])
                                    {{ $setting?->hasSecret($key) ? '••••••••' : __('Not set') }}
                                @else
                                    {{ $setting?->config[$key] ?? '—' }}
                                @endif
                            </dd>
                        </div>
                    @endforeach
                </dl>
                @if ($setting?->status_message)
                    <flux:text size="sm" class="mt-4">{{ $setting->status_message }}</flux:text>
                @endif

                @if ($provider === 'github')
                    <dl class="mt-4 space-y-2 border-t border-zinc-100 pt-4 text-sm dark:border-zinc-800">
                        <div>
                            <dt class="text-xs text-zinc-500">{{ __('Webhook URL (events: push, issues, pull requests, reviews, installation)') }}</dt>
                            <dd class="mt-1 break-all font-mono text-xs">{{ $webhookUrl }}</dd>
                        </div>
                        <div>
                            <dt class="text-xs text-zinc-500">{{ __('User authorization callback URL') }}</dt>
                            <dd class="mt-1 break-all font-mono text-xs">{{ $callbackUrl }}</dd>
                        </div>
                        <div>
                            <dt class="text-xs text-zinc-500">{{ __('Linked repositories') }}</dt>
                            <dd class="mt-1">{{ $repositoryCount }}</dd>
                        </div>
                    </dl>
                @endif

                <div class="mt-5 flex flex-wrap gap-2">
                    <flux:button size="sm" icon="pencil-square" wire:click="edit('{{ $provider }}')">{{ __('Configure') }}</flux:button>
                    <flux:button size="sm" variant="ghost" icon="signal" wire:click="check('{{ $provider }}')" wire:loading.attr="disabled">{{ __('Test connection') }}</flux:button>
                    @if ($provider === 'github' && $setting?->enabled)
                        <flux:button size="sm" variant="ghost" icon="arrow-path" wire:click="syncGitHub" wire:loading.attr="disabled">{{ __('Synchronize all') }}</flux:button>
                    @endif
                </div>
            </x-ui.panel>
        @endforeach

        <x-ui.panel :heading="__('Connection history')" :padded="false">
            @if ($history->isEmpty())
                <x-ui.empty-state icon="signal" :heading="__('No checks yet')" />
            @else
                <ul class="divide-y divide-zinc-100 dark:divide-zinc-800">
                    @foreach ($history as $entry)
                        <li class="flex items-center gap-3 px-5 py-3 text-sm">
                            <x-ui.badge :value="$entry->status" />
                            <span class="min-w-0 flex-1 truncate">{{ str_replace('integration.', '', $entry->check) }} · {{ $entry->summary }}</span>
                            <span class="shrink-0 text-xs text-zinc-500">{{ $entry->checked_at->diffForHumans() }}</span>
                        </li>
                    @endforeach
                </ul>
            @endif
        </x-ui.panel>

        <x-ui.panel :heading="__('Synchronization history')" :description="__('Scheduled (hourly), manual, webhook and installation runs. Errors are sanitized.')" :padded="false" class="lg:col-span-2">
            @if ($syncRuns->isEmpty())
                <x-ui.empty-state icon="arrow-path" :heading="__('No synchronization yet')" />
            @else
                <x-ui.table :caption="__('Synchronization history')">
                    <x-slot:head>
                        <x-ui.table.th>{{ __('Repository') }}</x-ui.table.th>
                        <x-ui.table.th>{{ __('Trigger') }}</x-ui.table.th>
                        <x-ui.table.th>{{ __('Status') }}</x-ui.table.th>
                        <x-ui.table.th>{{ __('Result') }}</x-ui.table.th>
                        <x-ui.table.th align="end">{{ __('Started') }}</x-ui.table.th>
                    </x-slot:head>
                    @foreach ($syncRuns as $run)
                        <tr wire:key="run-{{ $run->id }}">
                            <x-ui.table.td class="font-medium">{{ $run->repository_name }}</x-ui.table.td>
                            <x-ui.table.td>{{ $run->trigger }}</x-ui.table.td>
                            <x-ui.table.td><x-ui.badge :value="$run->status" /></x-ui.table.td>
                            <x-ui.table.td class="!whitespace-normal text-xs">
                                @if ($run->error)
                                    <span class="text-red-600 dark:text-red-400">{{ $run->error }}</span>
                                @else
                                    {{ collect($run->counts ?? [])->map(fn ($n, $k) => str_replace('_', ' ', $k).': '.$n)->join(', ') }}
                                @endif
                            </x-ui.table.td>
                            <x-ui.table.td align="end" class="text-xs text-zinc-500">{{ $run->started_at->diffForHumans() }}</x-ui.table.td>
                        </tr>
                    @endforeach
                </x-ui.table>
            @endif
        </x-ui.panel>
    </div>

    <flux:modal name="integration-form" class="w-full max-w-xl">
        @if ($editing)
            @php($definition = $definitions[$editing])
            @php($setting = $settings->get($editing))
            <form wire:submit="save" class="space-y-5">
                <flux:heading size="lg">{{ $definition['label'] }}</flux:heading>
                @foreach ($definition['fields'] as $key => $field)
                    <div wire:key="field-{{ $key }}">
                        @if ($field['multiline'] ?? false)
                            <flux:textarea wire:model="fields.{{ $key }}" :label="$field['label']" rows="4" class="font-mono" :placeholder="$setting?->hasSecret($key) ? __('Stored encrypted. Leave empty to keep it.') : ''" />
                        @else
                            <flux:input wire:model="fields.{{ $key }}" :type="$field['secret'] ? 'password' : 'text'" autocomplete="off" :label="$field['label']" :placeholder="$field['secret'] && $setting?->hasSecret($key) ? '••••••••' : ''" :description="$field['secret'] && $setting?->hasSecret($key) ? __('Stored encrypted. Leave empty to keep it.') : null" />
                        @endif
                        <flux:error name="{{ $key }}" />
                    </div>
                @endforeach
                <flux:checkbox wire:model="enabled" :label="__('Enable this integration')" />
                <flux:error name="enabled" />
                <div class="flex justify-end gap-2">
                    <flux:modal.close><flux:button variant="ghost">{{ __('Cancel') }}</flux:button></flux:modal.close>
                    <flux:button variant="primary" type="submit">{{ __('Save') }}</flux:button>
                </div>
            </form>
        @endif
    </flux:modal>
</div>
