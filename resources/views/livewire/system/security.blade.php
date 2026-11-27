<div>
    <x-ui.page-header :heading="__('Security')" :description="__('Super administrators, active sessions, roles and permissions.')" :breadcrumbs="[__('System') => route('system.dashboard'), __('Security') => null]">
        <x-slot:actions>
            <flux:button variant="primary" icon="user-plus" x-on:click="$flux.modal('invite-super-admin').show()">{{ __('Invite super administrator') }}</flux:button>
        </x-slot:actions>
    </x-ui.page-header>

    @error('user')
        <flux:callout variant="danger" icon="exclamation-triangle" class="mb-4" :heading="$message" />
    @enderror
    @error('session')
        <flux:callout variant="danger" icon="exclamation-triangle" class="mb-4" :heading="$message" />
    @enderror

    <div class="space-y-6">
        <x-ui.panel :heading="__('Super administrators')" :description="__('Two-factor authentication is mandatory. At least one active super administrator is always kept.')" :padded="false">
            <x-ui.table :caption="__('Super administrators')">
                <x-slot:head>
                    <x-ui.table.th>{{ __('Name') }}</x-ui.table.th>
                    <x-ui.table.th>{{ __('Two-factor') }}</x-ui.table.th>
                    <x-ui.table.th>{{ __('Status') }}</x-ui.table.th>
                    <x-ui.table.th align="end"><span class="sr-only">{{ __('Actions') }}</span></x-ui.table.th>
                </x-slot:head>
                @foreach ($superAdmins as $admin)
                    <tr wire:key="sa-{{ $admin->id }}">
                        <x-ui.table.td>
                            <div class="font-medium text-zinc-900 dark:text-white">{{ $admin->name }}</div>
                            <div class="text-xs text-zinc-500">{{ $admin->email }}</div>
                        </x-ui.table.td>
                        <x-ui.table.td>
                            <flux:badge size="sm" :color="$admin->hasConfirmedTwoFactor() ? 'green' : 'amber'">{{ $admin->hasConfirmedTwoFactor() ? __('Enabled') : __('Pending setup') }}</flux:badge>
                        </x-ui.table.td>
                        <x-ui.table.td>
                            <flux:badge size="sm" :color="$admin->is_active ? 'green' : 'zinc'">{{ $admin->is_active ? __('Active') : __('Deactivated') }}</flux:badge>
                        </x-ui.table.td>
                        <x-ui.table.td align="end">
                            @if ($admin->isNot(auth()->user()))
                                <flux:button size="sm" variant="ghost" wire:click="setActive({{ $admin->id }}, {{ $admin->is_active ? 'false' : 'true' }})" wire:confirm="{{ $admin->is_active ? __('Deactivate :name and end their sessions?', ['name' => $admin->name]) : __('Reactivate :name?', ['name' => $admin->name]) }}">
                                    {{ $admin->is_active ? __('Deactivate') : __('Reactivate') }}
                                </flux:button>
                            @else
                                <span class="text-xs text-zinc-500">{{ __('You') }}</span>
                            @endif
                        </x-ui.table.td>
                    </tr>
                @endforeach
            </x-ui.table>
        </x-ui.panel>

        <x-ui.panel :heading="__('Active sessions')" :padded="false">
            @if ($sessions === null)
                <x-ui.empty-state icon="computer-desktop" :heading="__('Session management unavailable')" :description="__('Sessions can be listed only with the database session driver (current: :driver).', ['driver' => config('session.driver')])" />
            @elseif ($sessions->isEmpty())
                <x-ui.empty-state icon="computer-desktop" :heading="__('No active sessions')" />
            @else
                <x-ui.table :caption="__('Active sessions')">
                    <x-slot:head>
                        <x-ui.table.th>{{ __('User') }}</x-ui.table.th>
                        <x-ui.table.th>{{ __('Device') }}</x-ui.table.th>
                        <x-ui.table.th>{{ __('IP address') }}</x-ui.table.th>
                        <x-ui.table.th>{{ __('Last activity') }}</x-ui.table.th>
                        <x-ui.table.th align="end"><span class="sr-only">{{ __('Actions') }}</span></x-ui.table.th>
                    </x-slot:head>
                    @foreach ($sessions as $session)
                        <tr wire:key="session-{{ $session->id }}">
                            <x-ui.table.td>
                                <div class="font-medium text-zinc-900 dark:text-white">{{ $session->name ?? '—' }}</div>
                                <div class="text-xs text-zinc-500">{{ $session->email }}</div>
                            </x-ui.table.td>
                            <x-ui.table.td class="max-w-xs truncate text-zinc-500" title="{{ $session->user_agent }}">{{ \Illuminate\Support\Str::limit((string) $session->user_agent, 60) }}</x-ui.table.td>
                            <x-ui.table.td class="tabular-nums">{{ $session->ip_address }}</x-ui.table.td>
                            <x-ui.table.td class="text-zinc-500">{{ \Illuminate\Support\Carbon::createFromTimestamp($session->last_activity)->diffForHumans() }}</x-ui.table.td>
                            <x-ui.table.td align="end">
                                @if ($session->id === $currentSession)
                                    <flux:badge size="sm" color="blue">{{ __('This device') }}</flux:badge>
                                @else
                                    <flux:button size="sm" variant="ghost" wire:click="revoke('{{ $session->id }}')" wire:confirm="{{ __('End this session?') }}">{{ __('End session') }}</flux:button>
                                @endif
                            </x-ui.table.td>
                        </tr>
                    @endforeach
                </x-ui.table>
                <x-ui.pagination :paginator="$sessions" />
            @endif
        </x-ui.panel>

        <x-ui.panel :heading="__('Roles and permissions')" :description="__('Defined in code (App\\Enums\\Role) and synchronized on deployment; read-only here so environments cannot drift.')" :padded="false">
            <div class="overflow-x-auto">
                <table class="min-w-full text-sm">
                    <thead>
                        <tr class="border-b border-zinc-200 text-start text-xs text-zinc-500 dark:border-zinc-800">
                            <th class="px-5 py-2.5 text-start font-medium">{{ __('Permission') }}</th>
                            @foreach ($roles as $role)
                                <th class="px-3 py-2.5 text-center font-medium">{{ $role->label() }}</th>
                            @endforeach
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-zinc-100 dark:divide-zinc-800">
                        @foreach (\App\Enums\Permission::cases() as $permission)
                            <tr>
                                <td class="px-5 py-2 font-mono text-xs">{{ $permission->value }}</td>
                                @foreach ($roles as $role)
                                    <td class="px-3 py-2 text-center">
                                        @if (in_array($permission, $role->permissions(), true))
                                            <flux:icon.check variant="micro" class="mx-auto text-green-600" aria-label="{{ __('Granted') }}" />
                                        @else
                                            <span class="text-zinc-300 dark:text-zinc-700" aria-label="{{ __('Not granted') }}">—</span>
                                        @endif
                                    </td>
                                @endforeach
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </x-ui.panel>
    </div>

    <flux:modal name="invite-super-admin" class="w-full max-w-md">
        <form wire:submit="invite" class="space-y-5">
            <flux:heading size="lg">{{ __('Invite super administrator') }}</flux:heading>
            <flux:text>{{ __('Creates a new account with technical access only. A set-password link is emailed; two-factor setup is required on first access.') }}</flux:text>
            <flux:input wire:model="name" :label="__('Name')" required />
            <flux:input wire:model="email" type="email" :label="__('Email address')" required />
            <div class="flex justify-end gap-2">
                <flux:modal.close><flux:button variant="ghost">{{ __('Cancel') }}</flux:button></flux:modal.close>
                <flux:button variant="primary" type="submit">{{ __('Send invitation') }}</flux:button>
            </div>
        </form>
    </flux:modal>
</div>
