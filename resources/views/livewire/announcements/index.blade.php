@php($user = auth()->user())
<div>
    <x-ui.page-header :heading="__('Announcements')" :description="__('Information published by the FreeDev administration for you.')">
        @if ($publisher)
            <x-slot:actions><flux:button variant="primary" icon="megaphone" wire:click="openForm">{{ __('New announcement') }}</flux:button></x-slot:actions>
        @endif
    </x-ui.page-header>

    @if ($publisher)
        <flux:radio.group wire:model.live="tab" variant="segmented" size="sm" class="mb-6 w-fit" :aria-label="__('Sections')">
            <flux:radio value="live" :label="__('Published')" />
            <flux:radio value="scheduled" :label="__('Scheduled')" />
            <flux:radio value="past" :label="__('Expired and withdrawn')" />
        </flux:radio.group>
    @endif

    @if ($announcements->isEmpty())
        <x-ui.panel>
            <x-ui.empty-state icon="megaphone" :heading="__('No announcements')" :description="$tab === 'live' ? __('Announcements for you will appear here.') : null" />
        </x-ui.panel>
    @else
        <div class="space-y-3">
            @foreach ($announcements as $announcement)
                @php($read = $announcement->reads->first())
                <article wire:key="announcement-{{ $announcement->id }}" id="announcement-{{ $announcement->id }}"
                    @class(['rounded-xl border bg-white p-5 dark:bg-zinc-900', 'border-red-300 dark:border-red-900' => $announcement->priority->value === 'critical', 'border-zinc-200 dark:border-zinc-800' => $announcement->priority->value !== 'critical', 'ring-2 ring-accent' => $highlight === $announcement->id])>
                    <header class="flex flex-wrap items-start gap-2">
                        <div class="min-w-0 flex-1">
                            <div class="flex flex-wrap items-center gap-2">
                                @if ($announcement->is_pinned)<flux:icon.bookmark variant="micro" class="text-amber-500" :aria-label="__('Pinned')" />@endif
                                <flux:heading size="lg" level="2">{{ $announcement->title }}</flux:heading>
                                @if ($announcement->priority->value !== 'normal')<x-ui.badge :value="$announcement->priority" />@endif
                            </div>
                            <flux:text size="sm" class="mt-1">
                                {{ __('By :name', ['name' => $announcement->author?->name ?? __('Administration')]) }} ·
                                <time datetime="{{ $announcement->publish_at->toIso8601String() }}">{{ \App\Support\UserTime::local($announcement->publish_at, $user)->isoFormat('lll') }}</time>
                                @if ($announcement->expires_at) · {{ __('Until :date', ['date' => \App\Support\UserTime::local($announcement->expires_at, $user)->isoFormat('lll')]) }}@endif
                                @if ($publisher) · {{ $announcement->audience->label() }}@endif
                            </flux:text>
                        </div>
                        @if ($publisher)
                            <div class="flex items-center gap-1">
                                @if ($announcement->withdrawn_at)
                                    <flux:badge size="sm" color="zinc">{{ __('Withdrawn') }}</flux:badge>
                                @elseif ($announcement->isScheduled())
                                    <flux:badge size="sm" color="blue">{{ __('Scheduled') }}</flux:badge>
                                @elseif ($announcement->isExpired())
                                    <flux:badge size="sm" color="zinc">{{ __('Expired') }}</flux:badge>
                                @endif
                                @can('update', $announcement)
                                    <flux:button size="xs" variant="ghost" icon="pencil-square" wire:click="openForm({{ $announcement->id }})" :aria-label="__('Edit')" />
                                    <flux:button size="xs" variant="ghost" icon="archive-box-x-mark" wire:click="confirmWithdraw({{ $announcement->id }})" :aria-label="__('Withdraw')" />
                                @endcan
                            </div>
                        @endif
                    </header>
                    <div class="ai-markdown mt-3">{!! $announcement->html !!}</div>
                    <footer class="mt-4 flex flex-wrap items-center gap-3 text-xs text-zinc-500 dark:text-zinc-400">
                        @if ($announcement->requires_acknowledgement && $announcement->isLive())
                            @if ($read?->acknowledged_at)
                                <span class="inline-flex items-center gap-1 text-emerald-600 dark:text-emerald-400"><flux:icon.check-circle variant="micro" />{{ __('You confirmed reading this on :date.', ['date' => $read->acknowledged_at->isoFormat('lll')]) }}</span>
                            @elseif (auth()->user()->can('acknowledge', $announcement))
                                <flux:button size="sm" variant="primary" icon="check" wire:click="acknowledge({{ $announcement->id }})">{{ __('I have read this') }}</flux:button>
                            @endif
                        @endif
                        @if ($publisher)
                            <span>{{ trans_choice(':count read|:count reads', $announcement->read_count, ['count' => $announcement->read_count]) }}</span>
                            @if ($announcement->requires_acknowledgement)
                                <span>{{ trans_choice(':count acknowledgement|:count acknowledgements', $announcement->acknowledged_count, ['count' => $announcement->acknowledged_count]) }}</span>
                            @endif
                        @endif
                    </footer>
                </article>
            @endforeach
        </div>
        <div class="mt-4">{{ $announcements->links() }}</div>
    @endif

    @if ($publisher)
        <flux:modal name="announcement-form" class="w-full max-w-2xl">
            <form wire:submit="save" class="space-y-5">
                <flux:heading size="lg">{{ $editingId ? __('Edit announcement') : __('New announcement') }}</flux:heading>
                <flux:input wire:model="title" :label="__('Title')" maxlength="160" required />
                <flux:textarea wire:model="body" :label="__('Message')" rows="6" maxlength="10000" :description="__('Markdown is supported.')" required />
                <div class="grid gap-5 sm:grid-cols-2">
                    <flux:select wire:model.live="audience" :label="__('Audience')">
                        @foreach ($audiences as $option)<flux:select.option :value="$option->value">{{ $option->label() }}</flux:select.option>@endforeach
                    </flux:select>
                    <flux:select wire:model="priority" :label="__('Priority')" :description="__('Important and critical announcements are also sent as notifications.')">
                        @foreach ($priorities as $option)<flux:select.option :value="$option->value">{{ $option->label() }}</flux:select.option>@endforeach
                    </flux:select>
                </div>
                @if (\App\Enums\AnnouncementAudience::from($audience)->targetType())
                    <div class="space-y-2">
                        <flux:input size="sm" icon="magnifying-glass" wire:model.live.debounce.300ms="targetSearch" :placeholder="__('Search')" :aria-label="__('Search recipients')" />
                        <flux:checkbox.group wire:model="target_ids" :label="__('Recipients')" class="max-h-48 overflow-y-auto rounded-md border border-zinc-200 p-3 dark:border-zinc-700">
                            @forelse ($targetOptions as $option)
                                <flux:checkbox :value="(string) $option['id']" :label="$option['label']" wire:key="target-{{ $audience }}-{{ $option['id'] }}" />
                            @empty
                                <flux:text size="sm">{{ __('No match.') }}</flux:text>
                            @endforelse
                        </flux:checkbox.group>
                        <flux:error name="target_ids" />
                        <flux:error name="target_ids.*" />
                    </div>
                @endif
                <div class="grid gap-5 sm:grid-cols-2">
                    <flux:input type="datetime-local" wire:model="publish_at" :label="__('Publish on')" :description="__('Leave empty to publish now. Time zone: :zone', ['zone' => $user->timezoneName()])" />
                    <flux:input type="datetime-local" wire:model="expires_at" :label="__('Expires on')" :description="__('Optional.')" />
                </div>
                <div class="flex flex-wrap gap-6">
                    <flux:checkbox wire:model="is_pinned" :label="__('Pin at the top')" />
                    <flux:checkbox wire:model="requires_acknowledgement" :label="__('Ask readers to confirm they read it')" />
                </div>
                <div class="flex justify-end gap-2">
                    <flux:modal.close><flux:button variant="ghost">{{ __('Cancel') }}</flux:button></flux:modal.close>
                    <flux:button type="submit" variant="primary">{{ __('Save') }}</flux:button>
                </div>
            </form>
        </flux:modal>

        <x-ui.confirm-dialog name="announcement-withdraw" :heading="__('Withdraw this announcement?')" :description="__('It is hidden from its audience. Read and acknowledgement records are kept.')">
            <flux:button variant="danger" wire:click="withdraw">{{ __('Withdraw') }}</flux:button>
        </x-ui.confirm-dialog>
    @endif
</div>
