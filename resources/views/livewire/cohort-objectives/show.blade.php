<div>
    <x-ui.page-header :heading="$objective->title" :description="__(':cohort cohort · defined by :name', ['cohort' => $objective->cohort->name, 'name' => $objective->author->name])"
        :breadcrumbs="[__('Cohort objectives') => route('cohort-objectives.index'), $objective->title => null]">
        <x-slot:actions>
            <x-ui.badge :value="$objective->status" />
            @if ($canCancel)
                <flux:modal.trigger name="objective-status-cancelled"><flux:button size="sm" variant="ghost">{{ __('Cancel objective') }}</flux:button></flux:modal.trigger>
            @endif
            @if ($canAchieve)
                <flux:modal.trigger name="objective-status-achieved"><flux:button size="sm" variant="primary" icon="trophy">{{ __('Mark as achieved') }}</flux:button></flux:modal.trigger>
            @endif
        </x-slot:actions>
    </x-ui.page-header>

    <div class="grid gap-6 lg:grid-cols-3">
        <div class="space-y-6 lg:col-span-2">
            <x-ui.panel :heading="__('Targets')" :description="trans_choice('Share of the :count active mentee of the cohort who completed each target.|Share of the :count active mentees of the cohort who completed each target.', $progress['mentees'])" :padded="false">
                <div class="border-b border-zinc-200 px-5 py-3 dark:border-zinc-800"><x-ui.progress :value="$progress['percent']" :label="__('Cohort progress')" tone="success" /></div>
                <ul class="divide-y divide-zinc-100 dark:divide-zinc-800">
                    @foreach ($objective->items as $item)
                        @php($info = $described[$item->item_type->value.':'.$item->item_id])
                        @php($p = $progress['items'][$item->id])
                        <li class="flex flex-col gap-2 px-5 py-3.5 sm:flex-row sm:items-center sm:gap-4" wire:key="item-{{ $item->id }}">
                            <flux:icon :icon="$item->item_type->icon()" variant="outline" class="hidden size-5 shrink-0 text-zinc-400 sm:block" />
                            <div class="min-w-0 flex-1">
                                <div class="flex flex-wrap items-center gap-2">
                                    <span class="text-sm font-medium text-zinc-900 dark:text-white">{{ $info['title'] }}</span>
                                    <flux:badge size="sm" color="zinc">{{ $item->item_type->label() }}</flux:badge>
                                    @if ($item->target_level)<flux:badge size="sm" color="blue">{{ __('Target: :level', ['level' => $item->target_level->value.' · '.$item->target_level->label()]) }}</flux:badge>@endif
                                </div>
                                <flux:text size="sm" class="mt-0.5">{{ $item->item_type->rule() }} · {{ __(':done of :total mentees', ['done' => $p['done'], 'total' => $progress['mentees']]) }}</flux:text>
                            </div>
                            <x-ui.progress class="sm:w-48" :value="$p['percent']" :label="$info['title']" />
                        </li>
                    @endforeach
                </ul>
            </x-ui.panel>
        </div>
        <div class="space-y-6">
            <x-ui.panel :heading="__('Objective')">
                <dl class="space-y-4 text-sm">
                    @if ($objective->description)<div><dt class="text-zinc-500 dark:text-zinc-400">{{ __('Description') }}</dt><dd class="mt-1 whitespace-pre-line text-zinc-900 dark:text-white">{{ $objective->description }}</dd></div>@endif
                    @if ($objective->expected_achievements)<div><dt class="text-zinc-500 dark:text-zinc-400">{{ __('Expected achievements') }}</dt><dd class="mt-1 whitespace-pre-line text-zinc-900 dark:text-white">{{ $objective->expected_achievements }}</dd></div>@endif
                    <div><dt class="text-zinc-500 dark:text-zinc-400">{{ __('Deadline') }}</dt><dd class="mt-1 text-zinc-900 dark:text-white">{{ $objective->due_on?->isoFormat('ll') ?? '—' }} @if ($objective->isOverdue())<flux:badge size="sm" color="red" class="ms-1">{{ __('Overdue') }}</flux:badge>@endif</dd></div>
                    <div><dt class="text-zinc-500 dark:text-zinc-400">{{ __('Responsible mentors') }}</dt><dd class="mt-1 text-zinc-900 dark:text-white">{{ $objective->mentors->pluck('name')->implode(', ') ?: '—' }}</dd></div>
                    @if ($objective->completed_at)<div><dt class="text-zinc-500 dark:text-zinc-400">{{ __('Achieved') }}</dt><dd class="mt-1 text-zinc-900 dark:text-white">{{ $objective->completed_at->isoFormat('ll') }}</dd></div>@endif
                </dl>
            </x-ui.panel>
        </div>
    </div>

    @if ($canAchieve)
        <x-ui.confirm-dialog name="objective-status-achieved" :heading="__('Mark the objective as achieved?')" :description="__('Administrators and responsible mentors are notified. This does not validate any individual work.')">
            <flux:button variant="primary" wire:click="setStatus('achieved')">{{ __('Mark as achieved') }}</flux:button>
        </x-ui.confirm-dialog>
    @endif
    @if ($canCancel)
        <x-ui.confirm-dialog name="objective-status-cancelled" :heading="__('Cancel the objective?')" :description="__('The objective is kept in the history but no longer followed.')">
            <flux:button variant="danger" wire:click="setStatus('cancelled')">{{ __('Cancel objective') }}</flux:button>
        </x-ui.confirm-dialog>
    @endif
</div>
