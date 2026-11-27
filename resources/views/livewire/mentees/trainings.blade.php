<div>
    <x-ui.panel :heading="__('Training')" :padded="false">
        @if ($canAssign)
            <x-slot:actions>
                <flux:button size="sm" icon="plus" wire:click="openAssign">{{ __('Assign training') }}</flux:button>
            </x-slot:actions>
        @endif

        @if ($assignments->isEmpty())
            <x-ui.empty-state icon="academic-cap" :heading="__('No training assigned')" :description="__('Training and learning paths assigned by the mentor appear here with their status.')" />
        @else
            <x-ui.table :caption="__('Training')">
                <x-slot:head>
                    <x-ui.table.th>{{ __('Training') }}</x-ui.table.th>
                    <x-ui.table.th>{{ __('Status') }}</x-ui.table.th>
                    <x-ui.table.th>{{ __('Due') }}</x-ui.table.th>
                </x-slot:head>
                @foreach ($assignments as $assignment)
                    <tr wire:key="ta-{{ $assignment->id }}">
                        <x-ui.table.td class="whitespace-normal">
                            <div class="font-medium text-zinc-900 dark:text-white">{{ $assignment->training->title }}</div>
                            @if ($assignment->learningPath)
                                <div class="text-xs text-zinc-500 dark:text-zinc-400">{{ __('Path: :name', ['name' => $assignment->learningPath->name]) }}</div>
                            @endif
                        </x-ui.table.td>
                        <x-ui.table.td>
                            <div class="flex items-center gap-2">
                                <x-ui.badge :value="$assignment->status" />
                                @if ($assignment->latestSubmission?->isPending())
                                    @can('review', $assignment->latestSubmission)
                                        <flux:link :href="route('reviews.show', $assignment->latestSubmission)" wire:navigate class="text-sm">{{ __('Review') }}</flux:link>
                                    @endcan
                                @endif
                            </div>
                        </x-ui.table.td>
                        <x-ui.table.td>
                            @if ($assignment->due_on)
                                <span @class(['text-red-600 dark:text-red-400 font-medium' => $assignment->isOverdue(), 'text-zinc-500' => ! $assignment->isOverdue()])>{{ $assignment->due_on->isoFormat('ll') }}</span>
                            @else
                                <span class="text-zinc-400">—</span>
                            @endif
                        </x-ui.table.td>
                    </tr>
                @endforeach
            </x-ui.table>
        @endif
    </x-ui.panel>

    @if ($canAssign)
        <flux:modal name="assign-training" class="w-full max-w-lg">
            <form wire:submit="assign" class="space-y-5">
                <div>
                    <flux:heading size="lg">{{ __('Assign training') }}</flux:heading>
                    <flux:text class="mt-1">{{ __('Training already assigned to this mentee is skipped.') }}</flux:text>
                </div>
                <flux:select wire:model="item" :label="__('Training or learning path')">
                    <flux:select.option value="">{{ __('Select…') }}</flux:select.option>
                    @if ($paths->isNotEmpty())
                        @foreach ($paths as $path)
                            <flux:select.option :value="'path:'.$path->id">{{ __('Learning path') }}: {{ $path->name }} ({{ trans_choice(':count step|:count steps', $path->trainings_count) }})</flux:select.option>
                        @endforeach
                    @endif
                    @foreach ($trainings as $training)
                        <flux:select.option :value="'training:'.$training->id">{{ $training->title }}</flux:select.option>
                    @endforeach
                </flux:select>
                <flux:input wire:model="due_on" :label="__('Due date')" type="date" :badge="__('Optional')" />
                <div class="flex justify-end gap-2">
                    <flux:modal.close><flux:button variant="ghost">{{ __('Cancel') }}</flux:button></flux:modal.close>
                    <flux:button variant="primary" type="submit">{{ __('Assign') }}</flux:button>
                </div>
            </form>
        </flux:modal>
    @endif
</div>
