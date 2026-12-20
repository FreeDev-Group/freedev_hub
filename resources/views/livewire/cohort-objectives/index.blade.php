<div>
    <x-ui.page-header :heading="__('Cohort objectives')" :description="__('Collective objectives per cohort. Progress is the share of the cohort’s mentees with validated achievements.')">
        @if ($canManage)
            <x-slot:actions><flux:button variant="primary" icon="plus" wire:click="openCreate">{{ __('New objective') }}</flux:button></x-slot:actions>
        @endif
    </x-ui.page-header>

    @if ($comparison->isNotEmpty())
        <x-ui.panel :heading="__('Cohort comparison')" :padded="false" class="mb-6">
            <x-ui.table :caption="__('Cohort comparison')">
                <x-slot:head>
                    <x-ui.table.th>{{ __('Cohort') }}</x-ui.table.th>
                    <x-ui.table.th align="end">{{ __('Objectives') }}</x-ui.table.th>
                    <x-ui.table.th align="end">{{ __('Achieved') }}</x-ui.table.th>
                    <x-ui.table.th align="end" class="hidden sm:table-cell">{{ __('Overdue') }}</x-ui.table.th>
                    <x-ui.table.th>{{ __('Average progress of active objectives') }}</x-ui.table.th>
                </x-slot:head>
                @foreach ($comparison as $row)
                    <tr wire:key="cmp-{{ $row['cohort']->id }}">
                        <x-ui.table.td>{{ $row['cohort']->name }} <span class="text-xs text-zinc-500">· {{ trans_choice(':count mentee|:count mentees', $row['mentees']) }}</span></x-ui.table.td>
                        <x-ui.table.td align="end" class="tabular-nums">{{ $row['objectives'] }}</x-ui.table.td>
                        <x-ui.table.td align="end" class="tabular-nums">{{ $row['achieved'] }}</x-ui.table.td>
                        <x-ui.table.td align="end" class="hidden tabular-nums sm:table-cell">{{ $row['overdue'] }}</x-ui.table.td>
                        <x-ui.table.td class="w-56"><x-ui.progress :value="$row['percent']" :label="__('Average progress')" /></x-ui.table.td>
                    </tr>
                @endforeach
            </x-ui.table>
        </x-ui.panel>
    @endif

    <x-ui.panel :padded="false">
        <x-ui.toolbar>
            <flux:input wire:model.live.debounce.300ms="search" icon="magnifying-glass" :placeholder="__('Search objectives')" class="sm:max-w-xs" :aria-label="__('Search')" clearable />
            <flux:select wire:model.live="cohort" class="sm:max-w-44" :aria-label="__('Cohort')">
                <flux:select.option value="">{{ __('All cohorts') }}</flux:select.option>
                @foreach ($cohorts as $option)<flux:select.option :value="$option->id">{{ $option->name }}</flux:select.option>@endforeach
            </flux:select>
            <flux:select wire:model.live="status" class="sm:max-w-40" :aria-label="__('Status')">
                @foreach ($statuses as $s)<flux:select.option :value="$s->value">{{ $s->label() }}</flux:select.option>@endforeach
                <flux:select.option value="all">{{ __('All') }}</flux:select.option>
            </flux:select>
        </x-ui.toolbar>

        <div wire:loading.delay.class="opacity-60">
        @if ($objectives->isEmpty())
            <x-ui.empty-state icon="trophy" :heading="__('No cohort objective')" :description="$canManage ? __('Define collective objectives from existing competencies, training, learning paths and projects.') : __('Objectives of the cohorts you follow appear here.')" />
        @else
            <ul class="divide-y divide-zinc-100 dark:divide-zinc-800">
                @foreach ($objectives as $objective)
                    <li class="flex flex-col gap-2 px-5 py-4 sm:flex-row sm:items-center sm:gap-4" wire:key="objective-{{ $objective->id }}">
                        <div class="min-w-0 flex-1">
                            <div class="flex flex-wrap items-center gap-2">
                                <a href="{{ route('cohort-objectives.show', $objective) }}" wire:navigate class="font-medium text-zinc-900 hover:underline dark:text-white">{{ $objective->title }}</a>
                                <x-ui.badge :value="$objective->status" />
                                @if ($objective->isOverdue())<flux:badge size="sm" color="red">{{ __('Overdue') }}</flux:badge>@endif
                            </div>
                            <flux:text size="sm" class="mt-0.5">
                                {{ $objective->cohort->name }} · {{ trans_choice(':count target|:count targets', $objective->items->count()) }}
                                @if ($objective->due_on) · {{ __('Due :date', ['date' => $objective->due_on->isoFormat('ll')]) }} @endif
                                @if ($objective->mentors->isNotEmpty()) · {{ $objective->mentors->pluck('name')->implode(', ') }} @endif
                            </flux:text>
                        </div>
                        <x-ui.progress class="sm:w-48" :value="$progress[$objective->id]['percent']" :label="__('Cohort progress')" />
                        @if ($canManage && $objective->status === \App\Enums\ObjectiveStatus::Active)
                            <flux:button size="sm" variant="ghost" icon="pencil-square" wire:click="edit({{ $objective->id }})" :aria-label="__('Edit')" />
                        @endif
                    </li>
                @endforeach
            </ul>
            <x-ui.pagination :paginator="$objectives" />
        @endif
        </div>
    </x-ui.panel>

    @if ($canManage)
        <flux:modal name="objective-form" class="w-full max-w-2xl">
            <form wire:submit="save" class="space-y-5">
                <flux:heading size="lg">{{ $editingId ? __('Edit cohort objective') : __('New cohort objective') }}</flux:heading>
                <div class="grid gap-5 sm:grid-cols-2">
                    <flux:select wire:model="form.cohort_id" :label="__('Cohort')" required>
                        <flux:select.option value="">{{ __('Choose…') }}</flux:select.option>
                        @foreach ($cohorts as $option)<flux:select.option :value="$option->id">{{ $option->name }}</flux:select.option>@endforeach
                    </flux:select>
                    <flux:input type="date" wire:model="form.due_on" :label="__('Deadline')" />
                </div>
                <flux:input wire:model="form.title" :label="__('Objective')" required />
                <flux:textarea wire:model="form.description" :label="__('Description')" rows="2" />
                <flux:textarea wire:model="form.expected_achievements" :label="__('Expected achievements')" rows="2" />

                <flux:field>
                    <flux:label>{{ __('Targets') }}</flux:label>
                    <div class="space-y-2">
                        @foreach ($items as $index => $row)
                            <div class="grid gap-2 sm:grid-cols-[10rem_1fr_8rem_auto]" wire:key="row-{{ $index }}">
                                <flux:select wire:model.live="items.{{ $index }}.item_type" :aria-label="__('Type')">
                                    @foreach ($itemTypes as $type)
                                        @continue($type === \App\Enums\PlanItemType::LearningPath && $options['learning_path']->isEmpty())
                                        <flux:select.option :value="$type->value">{{ $type->label() }}</flux:select.option>
                                    @endforeach
                                </flux:select>
                                <flux:select wire:model="items.{{ $index }}.item_id" :aria-label="__('Item')">
                                    <flux:select.option value="">{{ __('Choose…') }}</flux:select.option>
                                    @if ($row['item_type'] === 'skill')
                                        @foreach ($options['skill'] as $c) @foreach ($c->skills as $o)<flux:select.option :value="$o->id">{{ $c->name }} · {{ $o->name }}</flux:select.option>@endforeach @endforeach
                                    @elseif ($row['item_type'] === 'training')
                                        @foreach ($options['training'] as $o)<flux:select.option :value="$o->id">{{ $o->title }}</flux:select.option>@endforeach
                                    @elseif ($row['item_type'] === 'learning_path')
                                        @foreach ($options['learning_path'] as $o)<flux:select.option :value="$o->id">{{ $o->name }}</flux:select.option>@endforeach
                                    @else
                                        @foreach ($options['project'] as $o)<flux:select.option :value="$o->id">{{ $o->name }}</flux:select.option>@endforeach
                                    @endif
                                </flux:select>
                                @if ($row['item_type'] === 'skill')
                                    <flux:select wire:model="items.{{ $index }}.target_level" :aria-label="__('Target level')">
                                        @foreach ($levels as $level)<flux:select.option :value="$level->value">{{ $level->value }} · {{ $level->label() }}</flux:select.option>@endforeach
                                    </flux:select>
                                @else
                                    <span></span>
                                @endif
                                <flux:button variant="ghost" icon="x-mark" wire:click="removeRow({{ $index }})" :aria-label="__('Remove')" />
                            </div>
                        @endforeach
                    </div>
                    <flux:button size="sm" class="mt-2" icon="plus" wire:click="addRow">{{ __('Add target') }}</flux:button>
                    <flux:error name="items" />
                </flux:field>

                <flux:field>
                    <flux:label>{{ __('Responsible mentors') }}</flux:label>
                    <div class="max-h-40 overflow-y-auto rounded-lg border border-zinc-200 p-3 dark:border-zinc-700">
                        <flux:checkbox.group wire:model="form.mentor_ids">
                            @foreach ($options['mentors'] as $m)<flux:checkbox :value="(string) $m->id" :label="$m->name" />@endforeach
                        </flux:checkbox.group>
                    </div>
                    <flux:error name="mentor_ids" />
                </flux:field>

                <div class="flex justify-end gap-2">
                    <flux:modal.close><flux:button variant="ghost">{{ __('Cancel') }}</flux:button></flux:modal.close>
                    <flux:button variant="primary" type="submit">{{ __('Save') }}</flux:button>
                </div>
            </form>
        </flux:modal>
    @endif
</div>
