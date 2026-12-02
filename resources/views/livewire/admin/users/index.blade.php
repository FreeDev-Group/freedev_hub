<div>
    <x-ui.page-header :heading="__('Users')" :description="__('Accounts, roles and access to the platform.')">
        <x-slot:actions>
            <flux:button variant="primary" icon="plus" :href="route('admin.users.create')" wire:navigate>{{ __('New user') }}</flux:button>
        </x-slot:actions>
    </x-ui.page-header>

    <x-ui.panel :padded="false">
        <x-ui.toolbar>
            <flux:input wire:model.live.debounce.300ms="search" icon="magnifying-glass" :placeholder="__('Search by name or email')" class="sm:max-w-xs" :aria-label="__('Search')" clearable />
            <flux:select wire:model.live="role" class="sm:max-w-44" :aria-label="__('Role')">
                <flux:select.option value="">{{ __('All roles') }}</flux:select.option>
                @foreach ($roles as $option)
                    <flux:select.option :value="$option->value">{{ $option->label() }}</flux:select.option>
                @endforeach
            </flux:select>
            <flux:select wire:model.live="cohort" class="sm:max-w-44" :aria-label="__('Cohort')">
                <flux:select.option value="">{{ __('All cohorts') }}</flux:select.option>
                @foreach ($cohorts as $option)
                    <flux:select.option :value="$option->id">{{ $option->name }}</flux:select.option>
                @endforeach
            </flux:select>
            <flux:select wire:model.live="status" class="sm:max-w-48" :aria-label="__('Status')">
                <flux:select.option value="">{{ __('Any status') }}</flux:select.option>
                @foreach ($statuses as $option)
                    <flux:select.option :value="$option->value">{{ $option->label() }}</flux:select.option>
                @endforeach
            </flux:select>
            @if ($filtered)
                <flux:button variant="ghost" size="sm" wire:click="clearFilters">{{ __('Clear filters') }}</flux:button>
            @endif
        </x-ui.toolbar>

        @error('user')
            <flux:callout variant="danger" icon="exclamation-triangle" class="m-5" :heading="$message" />
        @enderror

        @if ($users->isEmpty())
            @if ($filtered)
                <x-ui.empty-state icon="magnifying-glass" :heading="__('No matching users')" :description="__('Try a different search or clear the filters.')" />
            @else
                <x-ui.empty-state icon="users" :heading="__('No users yet')" :description="__('Create the first account to get started.')" />
            @endif
        @else
            <x-ui.table :caption="__('Users')" wire:loading.class="opacity-60">
                <x-slot:head>
                    <x-ui.table.th sortable="name" :sort-by="$sortBy" :sort-direction="$sortDirection">{{ __('Name') }}</x-ui.table.th>
                    <x-ui.table.th>{{ __('Role') }}</x-ui.table.th>
                    <x-ui.table.th>{{ __('Cohort') }}</x-ui.table.th>
                    <x-ui.table.th sortable="status" :sort-by="$sortBy" :sort-direction="$sortDirection">{{ __('Status') }}</x-ui.table.th>
                    <x-ui.table.th class="hidden lg:table-cell">{{ __('Invitation sent') }}</x-ui.table.th>
                    <x-ui.table.th class="hidden lg:table-cell">{{ __('Activated') }}</x-ui.table.th>
                    <x-ui.table.th align="end"><span class="sr-only">{{ __('Actions') }}</span></x-ui.table.th>
                </x-slot:head>

                @foreach ($users as $member)
                    <tr wire:key="user-{{ $member->id }}">
                        <x-ui.table.td>
                            <div class="flex items-center gap-3">
                                <flux:avatar size="xs" :name="$member->name" :initials="$member->initials()" />
                                <div class="min-w-0">
                                    <div class="truncate font-medium text-zinc-900 dark:text-white">{{ $member->name }}</div>
                                    <div class="truncate text-xs text-zinc-500 dark:text-zinc-400">{{ $member->email }}</div>
                                </div>
                            </div>
                        </x-ui.table.td>
                        <x-ui.table.td>
                            @if ($role = $member->primaryRole())
                                <x-ui.badge :value="$role" />
                            @else
                                <span class="text-zinc-400">—</span>
                            @endif
                        </x-ui.table.td>
                        <x-ui.table.td>{{ $member->cohort?->name ?? '—' }}</x-ui.table.td>
                        <x-ui.table.td>
                            @php($accountStatus = $member->accountStatus())
                            <x-ui.badge :value="$accountStatus" />
                            @if ($accountStatus === \App\Enums\AccountStatus::DeliveryFailed && $member->invitation_error)
                                <div class="mt-1 max-w-56 truncate text-xs text-red-600 dark:text-red-400" title="{{ $member->invitation_error }}">{{ $member->invitation_error }}</div>
                            @elseif ($accountStatus === \App\Enums\AccountStatus::Pending && $member->invitation_expires_at)
                                <div class="mt-1 text-xs text-zinc-500">{{ __('Expires :time', ['time' => $member->invitation_expires_at->diffForHumans()]) }}</div>
                            @elseif ($accountStatus === \App\Enums\AccountStatus::Pending && ! $member->invitation_sent_at)
                                <div class="mt-1 text-xs text-zinc-500">{{ __('Invitation not sent yet') }}</div>
                            @endif
                        </x-ui.table.td>
                        <x-ui.table.td class="hidden lg:table-cell">
                            {{ $member->invitation_sent_at?->isoFormat('lll') ?? '—' }}
                        </x-ui.table.td>
                        <x-ui.table.td class="hidden lg:table-cell">
                            {{ $member->activated_at?->isoFormat('ll') ?? '—' }}
                        </x-ui.table.td>
                        <x-ui.table.td align="end">
                            @cannot('update', $member)
                                <span class="text-xs text-zinc-500">{{ __('Managed in System') }}</span>
                            @else
                            <flux:dropdown position="bottom" align="end">
                                <flux:button variant="ghost" size="sm" icon="ellipsis-horizontal" :aria-label="__('Actions for :name', ['name' => $member->name])" />
                                <flux:menu>
                                    <flux:menu.item icon="pencil-square" :href="route('admin.users.edit', $member)" wire:navigate>{{ __('Edit') }}</flux:menu.item>
                                    @if ($member->primaryRole() === \App\Enums\Role::Mentee)
                                        <flux:menu.item icon="identification" :href="route('mentees.show', $member)" wire:navigate>{{ __('View profile') }}</flux:menu.item>
                                    @endif
                                    @can('invite', $member)
                                        <flux:menu.item icon="envelope" wire:click="resendInvitation({{ $member->id }})">
                                            {{ $member->invitation_sent_at || $member->invitation_failed_at ? __('Resend invitation') : __('Send invitation') }}
                                        </flux:menu.item>
                                    @endcan
                                    @if ($member->is_active)
                                        @can('deactivate', $member)
                                            <flux:menu.separator />
                                            <flux:menu.item icon="no-symbol" variant="danger" wire:click="confirmDeactivation({{ $member->id }})">{{ __('Deactivate') }}</flux:menu.item>
                                        @endcan
                                    @else
                                        <flux:menu.item icon="arrow-path" wire:click="reactivate({{ $member->id }})">{{ __('Reactivate') }}</flux:menu.item>
                                    @endif
                                </flux:menu>
                            </flux:dropdown>
                            @endcannot
                        </x-ui.table.td>
                    </tr>
                @endforeach
            </x-ui.table>

            <x-ui.pagination :paginator="$users" />
        @endif
    </x-ui.panel>

    <x-ui.confirm-dialog
        name="confirm-deactivation"
        :heading="__('Deactivate :name?', ['name' => $confirming?->name])"
        :description="__('They will be signed out and unable to log in. Their history is kept and the account can be reactivated at any time.')"
    >
        <flux:button variant="danger" wire:click="deactivate">{{ __('Deactivate') }}</flux:button>
    </x-ui.confirm-dialog>
</div>
