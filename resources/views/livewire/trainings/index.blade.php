<div>
    @if ($openOnLoad)
        <div wire:init="edit"></div>
    @endif

    <x-ui.page-header :heading="__('Training')" :description="__('Internal and external learning resources linked to skills.')">
        <x-slot:actions>
            @if ($canManage)
                @feature('learning_paths')
                    <flux:button icon="map" :href="route('trainings.paths')" wire:navigate>{{ __('Learning paths') }}</flux:button>
                @endfeature
                <flux:button variant="primary" icon="plus" wire:click="edit">{{ __('New training') }}</flux:button>
            @endif
        </x-slot:actions>
    </x-ui.page-header>

    @if (auth()->user()->hasRoleEnum(\App\Enums\Role::Mentee))
        <flux:radio.group wire:model.live="tab" variant="segmented" size="sm" class="mb-4 w-fit" :aria-label="__('View')">
            <flux:radio value="mine" :label="__('Assigned to me')" />
            <flux:radio value="catalog" :label="__('Catalog')" />
        </flux:radio.group>
    @endif

    @if ($tab === 'mine')
        <x-ui.panel :padded="false">
            @if ($assignments->isEmpty())
                <x-ui.empty-state icon="academic-cap" :heading="__('No training assigned yet')" :description="__('Training assigned by your mentor will appear here. You can browse the catalog meanwhile.')" />
            @else
                <ul class="divide-y divide-zinc-100 dark:divide-zinc-800">
                    @foreach ($assignments as $assignment)
                        <li class="flex flex-col gap-3 px-5 py-4 sm:flex-row sm:items-center" wire:key="assignment-{{ $assignment->id }}">
                            <div class="min-w-0 flex-1">
                                <div class="flex flex-wrap items-center gap-2">
                                    <span class="font-medium text-zinc-900 dark:text-white">{{ $assignment->training->title }}</span>
                                    <x-ui.badge :value="$assignment->status" />
                                    @if ($assignment->isOverdue())
                                        <flux:badge size="sm" color="red" icon="clock">{{ __('Overdue') }}</flux:badge>
                                    @endif
                                </div>
                                <div class="mt-1 flex flex-wrap gap-x-3 gap-y-1 text-xs text-zinc-500 dark:text-zinc-400">
                                    <span>{{ $assignment->training->type->label() }}</span>
                                    @if ($assignment->learningPath)
                                        <span>{{ __('Path: :name', ['name' => $assignment->learningPath->name]) }}</span>
                                    @endif
                                    @if ($assignment->due_on)
                                        <span>{{ __('Due :date', ['date' => $assignment->due_on->isoFormat('ll')]) }}</span>
                                    @endif
                                    @if ($assignment->training->skills->isNotEmpty())
                                        <span>{{ $assignment->training->skills->pluck('name')->join(', ') }}</span>
                                    @endif
                                </div>
                            </div>
                            <div class="flex shrink-0 items-center gap-2">
                                @if ($assignment->training->resource_url)
                                    <flux:button size="sm" variant="ghost" icon:trailing="arrow-top-right-on-square" :href="$assignment->training->resource_url" target="_blank" rel="noopener noreferrer">{{ __('Open resource') }}</flux:button>
                                @endif
                                @can('start', $assignment)
                                    <flux:button size="sm" icon="play" wire:click="start({{ $assignment->id }})">{{ __('Start') }}</flux:button>
                                @endcan
                                @if ($assignment->status === \App\Enums\WorkStatus::InProgress)
                                    <flux:button size="sm" variant="primary" icon="paper-airplane" wire:click="$dispatch('open-submission', { type: 'training_assignment', id: {{ $assignment->id }} })">{{ __('Submit for review') }}</flux:button>
                                @elseif ($assignment->status === \App\Enums\WorkStatus::ChangesRequested)
                                    <flux:button size="sm" variant="primary" icon="play" wire:click="resume({{ $assignment->id }})">{{ __('Resume work') }}</flux:button>
                                @endif
                            </div>
                        </li>
                        @php($review = $assignment->latestSubmission?->review)
                        @if ($review && $assignment->status === \App\Enums\WorkStatus::ChangesRequested)
                            <li class="px-5 pb-4">
                                <flux:callout variant="warning" icon="arrow-uturn-left" :heading="__('Changes requested by :name', ['name' => $review->reviewer->name])" :text="$review->feedback" />
                            </li>
                        @endif
                    @endforeach
                </ul>
                <x-ui.pagination :paginator="$assignments" />
            @endif
        </x-ui.panel>
        @livewire(\App\Livewire\Reviews\SubmitWorkModal::class, key('submit-work'))
    @else
        <x-ui.panel :padded="false">
            <x-ui.toolbar>
                <flux:input wire:model.live.debounce.300ms="search" icon="magnifying-glass" :placeholder="__('Search training')" class="sm:max-w-xs" :aria-label="__('Search')" clearable />
                <flux:select wire:model.live="type" class="sm:max-w-40" :aria-label="__('Type')">
                    <flux:select.option value="">{{ __('All types') }}</flux:select.option>
                    @foreach ($types as $option)
                        <flux:select.option :value="$option->value">{{ $option->label() }}</flux:select.option>
                    @endforeach
                </flux:select>
                <flux:select wire:model.live="skill" class="sm:max-w-52" :aria-label="__('Skill')">
                    <flux:select.option value="">{{ __('All skills') }}</flux:select.option>
                    @foreach ($skills as $option)
                        <flux:select.option :value="$option->id">{{ $option->name }}</flux:select.option>
                    @endforeach
                </flux:select>
                @if ($canManage)
                    <flux:switch wire:model.live="showArchived" :label="__('Show archived')" />
                @endif
            </x-ui.toolbar>

            @if ($trainings->isEmpty())
                @if ($search !== '' || $type !== '' || $skill !== '')
                    <x-ui.empty-state icon="magnifying-glass" :heading="__('No matching training')" :description="__('Try a different search or clear the filters.')" />
                @else
                    <x-ui.empty-state icon="academic-cap" :heading="__('The catalog is empty')" :description="$canManage ? __('Add internal workshops or external courses and link them to skills.') : __('Training resources will be listed here once they are added.')" />
                @endif
            @else
                <x-ui.table :caption="__('Training catalog')" wire:loading.class="opacity-60">
                    <x-slot:head>
                        <x-ui.table.th>{{ __('Training') }}</x-ui.table.th>
                        <x-ui.table.th>{{ __('Type') }}</x-ui.table.th>
                        <x-ui.table.th>{{ __('Skills') }}</x-ui.table.th>
                        <x-ui.table.th align="end">{{ __('Hours') }}</x-ui.table.th>
                        <x-ui.table.th align="end"><span class="sr-only">{{ __('Actions') }}</span></x-ui.table.th>
                    </x-slot:head>
                    @foreach ($trainings as $training)
                        <tr wire:key="training-{{ $training->id }}">
                            <x-ui.table.td class="whitespace-normal">
                                <div class="flex items-center gap-2">
                                    <span @class(['font-medium', 'text-zinc-900 dark:text-white' => ! $training->isArchived(), 'text-zinc-400' => $training->isArchived()])>{{ $training->title }}</span>
                                    @if ($training->isArchived())
                                        <flux:badge size="sm">{{ __('Archived') }}</flux:badge>
                                    @endif
                                </div>
                                @if ($training->description)
                                    <div class="line-clamp-1 max-w-md text-xs text-zinc-500 dark:text-zinc-400">{{ $training->description }}</div>
                                @endif
                            </x-ui.table.td>
                            <x-ui.table.td><x-ui.badge :value="$training->type" /></x-ui.table.td>
                            <x-ui.table.td class="whitespace-normal">
                                <div class="flex max-w-xs flex-wrap gap-1">
                                    @forelse ($training->skills as $linked)
                                        <flux:badge size="sm" color="zinc">{{ $linked->name }}</flux:badge>
                                    @empty
                                        <span class="text-zinc-400">—</span>
                                    @endforelse
                                </div>
                            </x-ui.table.td>
                            <x-ui.table.td align="end" class="tabular-nums">{{ $training->estimated_hours ?? '—' }}</x-ui.table.td>
                            <x-ui.table.td align="end">
                                <div class="flex items-center justify-end gap-1">
                                    @if ($training->resource_url)
                                        <flux:button size="sm" variant="ghost" icon="arrow-top-right-on-square" :href="$training->resource_url" target="_blank" rel="noopener noreferrer" :aria-label="__('Open resource')" />
                                    @endif
                                    @if ($canManage)
                                        <flux:dropdown position="bottom" align="end">
                                            <flux:button size="sm" variant="ghost" icon="ellipsis-horizontal" :aria-label="__('Actions for :name', ['name' => $training->title])" />
                                            <flux:menu>
                                                <flux:menu.item icon="pencil-square" wire:click="edit({{ $training->id }})">{{ __('Edit') }}</flux:menu.item>
                                                <flux:menu.item :icon="$training->isArchived() ? 'arrow-uturn-left' : 'archive-box'" wire:click="toggleArchive({{ $training->id }})">
                                                    {{ $training->isArchived() ? __('Restore') : __('Archive') }}
                                                </flux:menu.item>
                                            </flux:menu>
                                        </flux:dropdown>
                                    @endif
                                </div>
                            </x-ui.table.td>
                        </tr>
                    @endforeach
                </x-ui.table>
                <x-ui.pagination :paginator="$trainings" />
            @endif
        </x-ui.panel>

        @if ($canManage)
            <flux:modal name="training-form" class="w-full max-w-2xl">
                <form wire:submit="save" class="space-y-5">
                    <flux:heading size="lg">{{ $editingId ? __('Edit training') : __('New training') }}</flux:heading>

                    <flux:input wire:model="title" :label="__('Title')" required />

                    <div class="grid gap-5 sm:grid-cols-3">
                        <flux:select wire:model.live="trainingType" :label="__('Type')">
                            @foreach ($types as $option)
                                <flux:select.option :value="$option->value">{{ $option->label() }}</flux:select.option>
                            @endforeach
                        </flux:select>
                        <flux:input wire:model="resource_url" :label="__('Resource URL')" type="url" placeholder="https://" class="sm:col-span-2" :badge="$trainingType === 'external' ? null : __('Optional')" />
                    </div>
                    <flux:error name="type" />

                    <flux:textarea wire:model="description" :label="__('Description')" rows="3" />
                    <flux:input wire:model="estimated_hours" :label="__('Estimated hours')" type="number" min="1" class="sm:max-w-40" :badge="__('Optional')" />

                    <flux:fieldset>
                        <flux:legend>{{ __('Skills developed') }}</flux:legend>
                        @if ($categories->flatMap->skills->isEmpty())
                            <flux:text size="sm">{{ __('No skills defined yet.') }}</flux:text>
                        @else
                            <flux:checkbox.group wire:model="skill_ids" class="max-h-56 space-y-4 overflow-y-auto rounded-lg border border-zinc-200 p-4 dark:border-zinc-700">
                                @foreach ($categories->filter(fn ($c) => $c->skills->isNotEmpty()) as $category)
                                    <div>
                                        <div class="mb-2 text-xs font-medium text-zinc-500 dark:text-zinc-400">{{ $category->name }}</div>
                                        <div class="grid gap-2 sm:grid-cols-2">
                                            @foreach ($category->skills as $option)
                                                <flux:checkbox :value="(string) $option->id" :label="$option->name" />
                                            @endforeach
                                        </div>
                                    </div>
                                @endforeach
                            </flux:checkbox.group>
                        @endif
                        <flux:error name="skill_ids" />
                    </flux:fieldset>

                    <div class="flex justify-end gap-2">
                        <flux:modal.close><flux:button variant="ghost">{{ __('Cancel') }}</flux:button></flux:modal.close>
                        <flux:button variant="primary" type="submit">{{ __('Save') }}</flux:button>
                    </div>
                </form>
            </flux:modal>
        @endif
    @endif
</div>
