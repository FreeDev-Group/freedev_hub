<div>
    <x-ui.page-header :heading="__('Evaluation templates')" :description="__('Criteria and weights mentors use to evaluate mentees at the end of a project.')">
        <x-slot:actions>
            <flux:button variant="primary" icon="plus" wire:click="create">{{ __('New template') }}</flux:button>
        </x-slot:actions>
    </x-ui.page-header>

    @error('template')
        <flux:callout variant="danger" icon="exclamation-triangle" class="mb-4" :heading="$message" />
    @enderror

    <div class="mb-4">
        <flux:checkbox wire:model.live="showArchived" :label="__('Show archived templates')" />
    </div>

    @if ($templates->isEmpty())
        <x-ui.panel :padded="false">
            <x-ui.empty-state icon="adjustments-horizontal" :heading="__('No evaluation templates')" :description="__('Create a template so mentors can evaluate mentees at the end of their projects.')">
                <flux:button size="sm" icon="plus" wire:click="create">{{ __('New template') }}</flux:button>
            </x-ui.empty-state>
        </x-ui.panel>
    @else
        <div class="grid gap-6 lg:grid-cols-2">
            @foreach ($templates as $template)
                <x-ui.panel wire:key="template-{{ $template->id }}" :heading="$template->name" :description="$template->description" :padded="false">
                    <x-slot:actions>
                        @if ($template->is_default)
                            <flux:badge size="sm" color="blue">{{ __('Default') }}</flux:badge>
                        @endif
                        @if ($template->isArchived())
                            <flux:badge size="sm">{{ __('Archived') }}</flux:badge>
                        @endif
                        <flux:dropdown position="bottom" align="end">
                            <flux:button variant="ghost" size="sm" icon="ellipsis-horizontal" :aria-label="__('Actions for :name', ['name' => $template->name])" />
                            <flux:menu>
                                <flux:menu.item icon="pencil-square" wire:click="edit({{ $template->id }})">{{ __('Edit') }}</flux:menu.item>
                                @if ($template->isArchived())
                                    <flux:menu.item icon="arrow-uturn-left" wire:click="setArchived({{ $template->id }}, false)">{{ __('Restore') }}</flux:menu.item>
                                @elseif (! $template->is_default)
                                    <flux:menu.item icon="archive-box" wire:click="setArchived({{ $template->id }}, true)">{{ __('Archive') }}</flux:menu.item>
                                @endif
                                @if (! $template->is_default && $template->evaluations_count === 0)
                                    <flux:menu.separator />
                                    <flux:menu.item icon="trash" variant="danger" wire:click="confirmDelete({{ $template->id }})">{{ __('Delete') }}</flux:menu.item>
                                @endif
                            </flux:menu>
                        </flux:dropdown>
                    </x-slot:actions>

                    <ul class="divide-y divide-zinc-100 dark:divide-zinc-800">
                        @foreach ($template->criteria as $criterion)
                            <li class="flex items-center gap-3 px-5 py-2.5 text-sm">
                                <span class="min-w-0 flex-1 truncate text-zinc-800 dark:text-zinc-200">{{ $criterion->name }}</span>
                                <div class="hidden w-24 sm:block"><flux:progress :value="$criterion->weight" /></div>
                                <span class="w-10 text-end tabular-nums text-zinc-500">{{ $criterion->weight }}%</span>
                            </li>
                        @endforeach
                    </ul>
                    <div class="border-t border-zinc-100 px-5 py-2.5 text-xs text-zinc-500 dark:border-zinc-800">
                        {{ trans_choice('Used in :count evaluation|Used in :count evaluations', $template->evaluations_count) }}
                    </div>
                </x-ui.panel>
            @endforeach
        </div>
    @endif

    <flux:modal name="template-form" class="w-full max-w-2xl">
        <form wire:submit="save" class="space-y-5">
            <div>
                <flux:heading size="lg">{{ $editingId ? __('Edit template') : __('New template') }}</flux:heading>
                <flux:text class="mt-1">{{ __('Each criterion is scored from 0 to 10. Weights must total 100%. Changes do not affect existing evaluations.') }}</flux:text>
            </div>

            <flux:input wire:model="name" :label="__('Name')" required />
            <flux:textarea wire:model="description" :label="__('Description')" rows="2" />
            <flux:checkbox wire:model="is_default" :label="__('Default template')" :description="__('Preselected when mentors start an evaluation.')" />

            <fieldset class="space-y-2">
                <div class="flex items-center justify-between">
                    <legend class="text-sm font-medium text-zinc-800 dark:text-white">{{ __('Criteria') }}</legend>
                    <span @class(['text-sm tabular-nums font-medium', 'text-green-600 dark:text-green-400' => $totalWeight === 100, 'text-red-600 dark:text-red-400' => $totalWeight !== 100])>
                        {{ __('Total: :total%', ['total' => $totalWeight]) }}
                    </span>
                </div>

                @foreach ($criteria as $i => $criterion)
                    <div wire:key="criterion-{{ $i }}" class="flex items-start gap-2">
                        <div class="flex-1">
                            <flux:input wire:model="criteria.{{ $i }}.name" size="sm" :placeholder="__('Criterion')" :aria-label="__('Criterion name')" />
                            <flux:error name="criteria.{{ $i }}.name" />
                        </div>
                        <div class="w-24">
                            <flux:input wire:model.live.debounce.400ms="criteria.{{ $i }}.weight" type="number" min="1" max="100" size="sm" suffix="%" :aria-label="__('Weight')" />
                            <flux:error name="criteria.{{ $i }}.weight" />
                        </div>
                        <flux:button size="sm" variant="ghost" icon="x-mark" wire:click="removeCriterion({{ $i }})" :aria-label="__('Remove criterion')" />
                    </div>
                @endforeach

                <flux:error name="criteria" />
                <flux:button size="sm" variant="ghost" icon="plus" wire:click="addCriterion">{{ __('Add criterion') }}</flux:button>
            </fieldset>
            <flux:error name="is_default" />

            <div class="flex justify-end gap-2">
                <flux:modal.close>
                    <flux:button variant="ghost">{{ __('Cancel') }}</flux:button>
                </flux:modal.close>
                <flux:button variant="primary" type="submit">{{ __('Save') }}</flux:button>
            </div>
        </form>
    </flux:modal>

    <x-ui.confirm-dialog
        name="confirm-template-delete"
        :heading="__('Delete :name?', ['name' => $deleting?->name])"
        :description="__('This cannot be undone. Only templates that were never used can be deleted.')"
    >
        <flux:button variant="danger" wire:click="delete">{{ __('Delete') }}</flux:button>
    </x-ui.confirm-dialog>
</div>
