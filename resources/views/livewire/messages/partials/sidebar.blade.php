<div class="flex h-12 shrink-0 items-center gap-1 border-b border-zinc-200 px-3 dark:border-zinc-800">
    <h1 class="flex-1 text-sm font-semibold text-zinc-900 dark:text-white">{{ __('Messages') }}</h1>
    <flux:tooltip :content="__('Search messages')" position="bottom">
        <flux:button size="sm" variant="ghost" square icon="magnifying-glass" :href="route('messages.search')" wire:navigate :aria-label="__('Search messages')" />
    </flux:tooltip>
    @if ($creatableScopes)
        <flux:dropdown position="bottom" align="end">
            <flux:button size="sm" variant="ghost" square icon="hashtag" :aria-label="__('New channel')" />
            <flux:menu class="max-h-80 min-w-56 overflow-y-auto">
                <flux:menu.heading>{{ __('New channel in…') }}</flux:menu.heading>
                @foreach ($creatableScopes as $scope)
                    <flux:menu.item wire:click="openChannelForm('{{ $scope['scope'] }}')" wire:key="scope-{{ $scope['scope'] }}">{{ $scope['label'] }}</flux:menu.item>
                @endforeach
            </flux:menu>
        </flux:dropdown>
    @endif
    <flux:modal.trigger name="msg-new">
        <flux:tooltip :content="__('New message')" position="bottom">
            <flux:button size="sm" variant="ghost" square icon="pencil-square" :aria-label="__('New message')" />
        </flux:tooltip>
    </flux:modal.trigger>
</div>

<div class="space-y-2 border-b border-zinc-200 p-3 dark:border-zinc-800">
    <flux:input size="sm" icon="magnifying-glass" wire:model.live.debounce.300ms="search" :placeholder="__('Find a person or channel')" :aria-label="__('Find a person or channel')" clearable />
    <div class="-mx-1 flex gap-1 overflow-x-auto px-1" role="tablist" aria-label="{{ __('Filter conversations') }}">
        @foreach (['all' => __('All'), 'unread' => __('Unread'), 'direct' => __('Direct'), 'channels' => __('Channels'), 'pinned' => __('Pinned'), 'archived' => __('Archived')] as $key => $label)
            <button type="button" role="tab" wire:click="$set('filter', '{{ $key }}')" aria-selected="{{ $filter === $key ? 'true' : 'false' }}"
                @class(['shrink-0 rounded-md px-2 py-1 text-xs font-medium transition', 'bg-zinc-900 text-white dark:bg-white dark:text-zinc-900' => $filter === $key, 'text-zinc-600 hover:bg-zinc-100 dark:text-zinc-400 dark:hover:bg-zinc-800' => $filter !== $key])>
                {{ $label }}
            </button>
        @endforeach
    </div>
</div>

@if ($share !== '' && $referenceChip)
    <div class="flex items-start gap-2 border-b border-zinc-200 bg-accent/5 px-3 py-2 text-xs text-zinc-700 dark:border-zinc-800 dark:text-zinc-300">
        <flux:icon :icon="$referenceChip['icon']" variant="micro" class="mt-0.5 shrink-0" />
        <span class="min-w-0 flex-1">{{ __('Choose a conversation to share “:title”.', ['title' => $referenceChip['title']]) }}</span>
        <button type="button" wire:click="clearReference" class="text-zinc-500 hover:text-zinc-900 dark:hover:text-white" aria-label="{{ __('Cancel sharing') }}"><flux:icon.x-mark variant="micro" /></button>
    </div>
@endif

<nav class="min-h-0 flex-1 overflow-y-auto" aria-label="{{ __('Conversation list') }}">
    @forelse ($conversations as $item)
        @php
            $unread = (int) $item->unread_count;
            $other = $item->counterpart($user);
            $current = $conversation?->id === $item->id;
        @endphp
        <a href="{{ route('messages.index', array_filter(['conversation' => $item->id, 'share' => $share ?: null])) }}" wire:navigate wire:key="conv-{{ $item->id }}"
            @class(['flex items-center gap-3 border-b border-zinc-100 px-3 py-2.5 transition dark:border-zinc-800/60', 'bg-zinc-100 dark:bg-zinc-800' => $current, 'hover:bg-zinc-50 dark:hover:bg-zinc-800/50' => ! $current])
            @if ($current) aria-current="page" @endif>
            @if ($item->isDirect())
                <flux:avatar size="sm" :name="$other?->name ?? '?'" :initials="$other?->initials() ?? '?'" />
            @else
                <span class="flex size-8 shrink-0 items-center justify-center rounded-lg border border-zinc-200 bg-zinc-50 dark:border-zinc-700 dark:bg-zinc-800" aria-hidden="true">
                    <flux:icon :icon="$item->icon()" variant="micro" class="text-zinc-500 dark:text-zinc-400" />
                </span>
            @endif
            <span class="min-w-0 flex-1">
                <span class="flex items-center gap-1">
                    <span @class(['truncate text-sm', 'font-semibold text-zinc-900 dark:text-white' => $unread, 'font-medium text-zinc-800 dark:text-zinc-200' => ! $unread])>{{ $item->title($user) }}</span>
                    @if ($item->state_pinned_at)<flux:icon.bookmark variant="micro" class="size-3 shrink-0 text-zinc-400" :aria-label="__('Pinned')" />@endif
                    @if ($item->state_muted_at)<flux:icon.bell-slash variant="micro" class="size-3 shrink-0 text-zinc-400" :aria-label="__('Muted')" />@endif
                    @if ($item->archived_at)<flux:icon.archive-box variant="micro" class="size-3 shrink-0 text-zinc-400" :aria-label="__('Archived channel')" />@endif
                </span>
                <span class="block truncate text-xs text-zinc-500 dark:text-zinc-400">
                    {{ $item->isDirect() ? __('Direct message') : $item->scopeLabel() }}
                </span>
            </span>
            <span class="flex shrink-0 flex-col items-end gap-1">
                @if ($item->last_message_at)
                    <time class="text-[11px] text-zinc-400" datetime="{{ $item->last_message_at->toIso8601String() }}">{{ $item->last_message_at->isToday() ? $item->last_message_at->format('H:i') : $item->last_message_at->isoFormat('ll') }}</time>
                @endif
                @if ($unread)
                    <span class="flex h-4 min-w-4 items-center justify-center rounded-full bg-accent px-1 text-[10px] font-semibold leading-none text-accent-foreground">
                        <span class="sr-only">{{ trans_choice(':count unread message|:count unread messages', $unread, ['count' => $unread]) }}</span>
                        <span aria-hidden="true">{{ $unread > 99 ? '99+' : $unread }}</span>
                    </span>
                @endif
            </span>
        </a>
    @empty
        <x-ui.empty-state icon="chat-bubble-left-right" class="!py-10"
            :heading="$search !== '' || $filter !== 'all' ? __('No matching conversations') : __('No conversations yet')"
            :description="$search !== '' || $filter !== 'all' ? __('Try another filter or search.') : __('Start a conversation with someone you work with.')" />
    @endforelse
</nav>
