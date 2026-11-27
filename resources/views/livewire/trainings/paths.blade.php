<div>
    <x-ui.page-header :heading="__('Learning paths')" :description="__('Ordered sequences of training that can be assigned in one step.')" :breadcrumbs="[__('Training') => route('trainings.index'), __('Learning paths') => null]">
        <x-slot:actions>
            <flux:button variant="primary" icon="plus" wire:click="edit" :disabled="$available->isEmpty()">{{ __('New learning path') }}</flux:button>
        </x-slot:actions>
    </x-ui.page-header>

    @if ($paths->isEmpty())
        <x-ui.panel :padded="false">
            <x-ui.empty-state icon="map" :heading="__('No learning paths yet')" :description="$available->isEmpty() ? __('Add training to the catalog first, then group it into paths.') : __('Group catalog training into an ordered path, e.g. “Laravel fundamentals”.')" />
        </x-ui.panel>
    @else
        <div class="grid gap-6 md:grid-cols-2">
            @foreach ($paths as $path)
                <x-ui.panel :heading="$path->name" :description="$path->description" :padded="false" wire:key="path-{{ $path->id }}">
                    <x-slot:actions>
                        <flux:button size="sm" variant="ghost" icon="pencil-square" wire:click="edit({{ $path->id }})" :aria-label="__('Edit :name', ['name' => $path->name])" />
                    </x-slot:actions>
                    <ol class="divide-y divide-zinc-100 dark:divide-zinc-800">
                        @foreach ($path->trainings as $training)
                            <li class="flex items-center gap-3 px-5 py-2.5 text-sm">
                                <span class="flex size-6 shrink-0 items-center justify-center rounded-full bg-zinc-100 text-xs font-medium text-zinc-600 tabular-nums dark:bg-zinc-800 dark:text-zinc-300">{{ $loop->iteration }}</span>
                                <span @class(['flex-1 truncate', 'text-zinc-400 line-through' => $training->isArchived(), 'text-zinc-800 dark:text-zinc-200' => ! $training->isArchived()])>{{ $training->title }}</span>
                                @if ($training->estimated_hours)
                                    <span class="text-xs text-zinc-500 tabular-nums">{{ $training->estimated_hours }} h</span>
                                @endif
                            </li>
                        @endforeach
                    </ol>
                </x-ui.panel>
            @endforeach
        </div>
    @endif

    <flux:modal name="path-form" class="w-full max-w-lg">
        <form wire:submit="save" class="space-y-5">
            <flux:heading size="lg">{{ $editingId ? __('Edit learning path') : __('New learning path') }}</flux:heading>
            <flux:input wire:model="name" :label="__('Name')" required />
            <flux:textarea wire:model="description" :label="__('Description')" rows="2" />

            <flux:fieldset>
                <flux:legend>{{ __('Steps') }}</flux:legend>
                @if ($steps)
                    <ol class="mb-3 divide-y divide-zinc-100 rounded-lg border border-zinc-200 dark:divide-zinc-800 dark:border-zinc-700">
                        @foreach ($steps as $i => $id)
                            <li class="flex items-center gap-2 px-3 py-2 text-sm" wire:key="step-{{ $id }}">
                                <span class="w-5 text-xs text-zinc-500 tabular-nums">{{ $i + 1 }}.</span>
                                <span class="flex-1 truncate">{{ $stepTrainings[$id]->title ?? '' }}</span>
                                <flux:button size="xs" variant="ghost" icon="arrow-up" wire:click="moveStep({{ $i }}, -1)" :disabled="$loop->first" :aria-label="__('Move up')" />
                                <flux:button size="xs" variant="ghost" icon="arrow-down" wire:click="moveStep({{ $i }}, 1)" :disabled="$loop->last" :aria-label="__('Move down')" />
                                <flux:button size="xs" variant="ghost" icon="x-mark" wire:click="removeStep({{ $i }})" :aria-label="__('Remove')" />
                            </li>
                        @endforeach
                    </ol>
                @endif
                <div class="flex gap-2">
                    <flux:select wire:model="addTrainingId" :aria-label="__('Add training')" class="flex-1">
                        <flux:select.option value="">{{ __('Add training…') }}</flux:select.option>
                        @foreach ($available->reject(fn ($t) => in_array($t->id, $steps, true)) as $option)
                            <flux:select.option :value="$option->id">{{ $option->title }}</flux:select.option>
                        @endforeach
                    </flux:select>
                    <flux:button wire:click="addStep" icon="plus">{{ __('Add') }}</flux:button>
                </div>
                <flux:error name="training_ids" />
            </flux:fieldset>

            <div class="flex justify-end gap-2">
                <flux:modal.close><flux:button variant="ghost">{{ __('Cancel') }}</flux:button></flux:modal.close>
                <flux:button variant="primary" type="submit">{{ __('Save') }}</flux:button>
            </div>
        </form>
    </flux:modal>
</div>
