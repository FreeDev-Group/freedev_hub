<div>
    @if ($openOnLoad)
        <div wire:init="create"></div>
    @endif

    <x-ui.page-header :heading="__('Cohorts')" :description="__('Groups of mentees progressing through the programme together.')">
        <x-slot:actions>
            <flux:button variant="primary" icon="plus" wire:click="create">{{ __('New cohort') }}</flux:button>
        </x-slot:actions>
    </x-ui.page-header>

    <x-ui.panel :padded="false">
        <x-ui.toolbar>
            <flux:input wire:model.live.debounce.300ms="search" icon="magnifying-glass" :placeholder="__('Search cohorts')" class="sm:max-w-xs" :aria-label="__('Search')" clearable />
            <flux:select wire:model.live="status" class="sm:max-w-44" :aria-label="__('Status')">
                <flux:select.option value="">{{ __('Any status') }}</flux:select.option>
                @foreach ($statuses as $option)
                    <flux:select.option :value="$option->value">{{ $option->label() }}</flux:select.option>
                @endforeach
            </flux:select>
        </x-ui.toolbar>

        @if ($cohorts->isEmpty())
            @if ($filtered)
                <x-ui.empty-state icon="magnifying-glass" :heading="__('No matching cohorts')" :description="__('Try a different search or status.')" />
            @else
                <x-ui.empty-state icon="rectangle-group" :heading="__('No cohorts yet')" :description="__('Create a cohort to group mentees who start the programme together.')">
                    <flux:button size="sm" icon="plus" wire:click="create">{{ __('New cohort') }}</flux:button>
                </x-ui.empty-state>
            @endif
        @else
            <x-ui.table :caption="__('Cohorts')" wire:loading.class="opacity-60">
                <x-slot:head>
                    <x-ui.table.th sortable="name" :sort-by="$sortBy" :sort-direction="$sortDirection">{{ __('Name') }}</x-ui.table.th>
                    <x-ui.table.th sortable="status" :sort-by="$sortBy" :sort-direction="$sortDirection">{{ __('Status') }}</x-ui.table.th>
                    <x-ui.table.th sortable="period" :sort-by="$sortBy" :sort-direction="$sortDirection">{{ __('Period') }}</x-ui.table.th>
                    <x-ui.table.th align="end" sortable="mentees" :sort-by="$sortBy" :sort-direction="$sortDirection">{{ __('Mentees') }}</x-ui.table.th>
                    <x-ui.table.th align="end"><span class="sr-only">{{ __('Actions') }}</span></x-ui.table.th>
                </x-slot:head>

                @foreach ($cohorts as $cohort)
                    <tr wire:key="cohort-{{ $cohort->id }}">
                        <x-ui.table.td>
                            <div class="font-medium text-zinc-900 dark:text-white">{{ $cohort->name }}</div>
                            @if ($cohort->description)
                                <div class="max-w-sm truncate text-xs text-zinc-500 dark:text-zinc-400">{{ $cohort->description }}</div>
                            @endif
                        </x-ui.table.td>
                        <x-ui.table.td><x-ui.badge :value="$cohort->status" /></x-ui.table.td>
                        <x-ui.table.td class="text-zinc-500">
                            {{ $cohort->starts_on?->isoFormat('ll') ?? '—' }} – {{ $cohort->ends_on?->isoFormat('ll') ?? '—' }}
                        </x-ui.table.td>
                        <x-ui.table.td align="end" class="tabular-nums">
                            <flux:link :href="route('admin.users.index', ['cohort' => $cohort->id, 'role' => 'mentee'])" wire:navigate variant="subtle">{{ $cohort->mentees_count }}</flux:link>
                        </x-ui.table.td>
                        <x-ui.table.td align="end">
                            <flux:dropdown position="bottom" align="end">
                                <flux:button variant="ghost" size="sm" icon="ellipsis-horizontal" :aria-label="__('Actions for :name', ['name' => $cohort->name])" />
                                <flux:menu>
                                    <flux:menu.item icon="pencil-square" wire:click="edit({{ $cohort->id }})">{{ __('Edit') }}</flux:menu.item>
                                    <flux:menu.separator />
                                    <flux:menu.item icon="trash" variant="danger" wire:click="confirmDelete({{ $cohort->id }})">{{ __('Delete') }}</flux:menu.item>
                                </flux:menu>
                            </flux:dropdown>
                        </x-ui.table.td>
                    </tr>
                @endforeach
            </x-ui.table>

            <x-ui.pagination :paginator="$cohorts" />
        @endif
    </x-ui.panel>

    <flux:modal name="cohort-form" class="w-full max-w-lg">
        <form wire:submit="save" class="space-y-5">
            <flux:heading size="lg">{{ $editingId ? __('Edit cohort') : __('New cohort') }}</flux:heading>

            <flux:input wire:model="name" :label="__('Name')" required />
            <flux:textarea wire:model="description" :label="__('Description')" rows="3" />

            <div class="grid gap-5 sm:grid-cols-2">
                <flux:input wire:model="starts_on" :label="__('Start date')" type="date" />
                <flux:input wire:model="ends_on" :label="__('End date')" type="date" />
            </div>

            <flux:select wire:model="cohortStatus" :label="__('Status')">
                @foreach ($statuses as $option)
                    <flux:select.option :value="$option->value">{{ $option->label() }}</flux:select.option>
                @endforeach
            </flux:select>
            <flux:error name="status" />

            <div class="flex justify-end gap-2">
                <flux:modal.close>
                    <flux:button variant="ghost">{{ __('Cancel') }}</flux:button>
                </flux:modal.close>
                <flux:button variant="primary" type="submit">{{ __('Save') }}</flux:button>
            </div>
        </form>
    </flux:modal>

    <x-ui.confirm-dialog
        name="confirm-cohort-delete"
        :heading="__('Delete :name?', ['name' => $deleting?->name])"
        :description="__('This cannot be undone. Only cohorts without members can be deleted.')"
    >
        <flux:button variant="danger" wire:click="delete">{{ __('Delete') }}</flux:button>
    </x-ui.confirm-dialog>

    @error('cohort')
        <flux:callout variant="danger" icon="exclamation-triangle" class="mt-4" :heading="$message" />
    @enderror
</div>
