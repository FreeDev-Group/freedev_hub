<div>
    <x-ui.panel :heading="__('Milestones')" :description="__('Key deliverables and deadlines.')" :padded="false">
        @if ($canManage)
            <x-slot:actions>
                <flux:button size="sm" icon="plus" wire:click="edit">{{ __('New milestone') }}</flux:button>
            </x-slot:actions>
        @endif

        @if ($milestones->isEmpty())
            <x-ui.empty-state icon="flag" :heading="__('No milestones yet')" :description="__('Milestones group tasks around deliverables and deadlines.')" />
        @else
            <ul class="divide-y divide-zinc-100 dark:divide-zinc-800">
                @foreach ($milestones as $milestone)
                    @php($progress = $milestone->tasks_count ? (int) round($milestone->validated_tasks_count / $milestone->tasks_count * 100) : 0)
                    <li class="flex flex-col gap-3 px-5 py-4 sm:flex-row sm:items-center" wire:key="milestone-{{ $milestone->id }}">
                        <div class="min-w-0 flex-1">
                            <div class="flex flex-wrap items-center gap-2">
                                <span @class(['font-medium', 'text-zinc-900 dark:text-white' => ! $milestone->completed_at, 'text-zinc-500 line-through' => $milestone->completed_at])>{{ $milestone->title }}</span>
                                @if ($milestone->completed_at)
                                    <flux:badge size="sm" color="green">{{ __('Completed') }}</flux:badge>
                                @elseif ($milestone->isOverdue())
                                    <flux:badge size="sm" color="red">{{ __('Overdue') }}</flux:badge>
                                @endif
                            </div>
                            <div class="mt-1 text-xs text-zinc-500 dark:text-zinc-400">
                                {{ $milestone->due_on ? __('Due :date', ['date' => $milestone->due_on->isoFormat('ll')]) : __('No due date') }}
                                · {{ __(':done of :total tasks validated', ['done' => $milestone->validated_tasks_count, 'total' => $milestone->tasks_count]) }}
                            </div>
                        </div>
                        <div class="w-full sm:w-40"><flux:progress :value="$progress" :aria-label="__('Progress')" /></div>
                        @if ($canManage)
                            <flux:dropdown position="bottom" align="end">
                                <flux:button size="sm" variant="ghost" icon="ellipsis-horizontal" :aria-label="__('Actions for :name', ['name' => $milestone->title])" />
                                <flux:menu>
                                    <flux:menu.item icon="pencil-square" wire:click="edit({{ $milestone->id }})">{{ __('Edit') }}</flux:menu.item>
                                    <flux:menu.item :icon="$milestone->completed_at ? 'arrow-uturn-left' : 'check'" wire:click="toggleComplete({{ $milestone->id }})">
                                        {{ $milestone->completed_at ? __('Reopen') : __('Mark as completed') }}
                                    </flux:menu.item>
                                    <flux:menu.separator />
                                    <flux:menu.item icon="trash" variant="danger" wire:click="delete({{ $milestone->id }})" wire:confirm="{{ __('Delete this milestone? Its tasks are kept.') }}">{{ __('Delete') }}</flux:menu.item>
                                </flux:menu>
                            </flux:dropdown>
                        @endif
                    </li>
                @endforeach
            </ul>
        @endif
    </x-ui.panel>

    @if ($canManage)
        <flux:modal name="milestone-form" class="w-full max-w-lg">
            <form wire:submit="save" class="space-y-5">
                <flux:heading size="lg">{{ $editingId ? __('Edit milestone') : __('New milestone') }}</flux:heading>
                <flux:input wire:model="title" :label="__('Title')" required />
                <flux:textarea wire:model="description" :label="__('Description')" rows="2" />
                <flux:input wire:model="due_on" :label="__('Due date')" type="date" class="sm:max-w-52" />
                <div class="flex justify-end gap-2">
                    <flux:modal.close><flux:button variant="ghost">{{ __('Cancel') }}</flux:button></flux:modal.close>
                    <flux:button variant="primary" type="submit">{{ __('Save') }}</flux:button>
                </div>
            </form>
        </flux:modal>
    @endif
</div>
