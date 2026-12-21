@php($title = $conversation->title($user))
<header class="flex h-12 shrink-0 items-center gap-2 border-b border-zinc-200 px-2 sm:px-4 dark:border-zinc-800">
    <flux:button size="sm" variant="ghost" square icon="arrow-left" class="lg:hidden" :href="route('messages.index', array_filter(['filter' => $filter !== 'all' ? $filter : null]))" wire:navigate :aria-label="__('Back to conversations')" />
    @if ($conversation->isDirect())
        <span class="relative">
            <flux:avatar size="xs" :name="$counterpart?->name ?? '?'" :initials="$counterpart?->initials() ?? '?'" />
            @if ($online)<span class="absolute -bottom-0.5 -end-0.5 size-2.5 rounded-full border-2 border-white bg-emerald-500 dark:border-zinc-900" aria-hidden="true"></span>@endif
        </span>
    @else
        <flux:icon :icon="$conversation->icon()" variant="micro" class="shrink-0 text-zinc-500" />
    @endif
    <div class="min-w-0 flex-1">
        <h2 class="truncate text-sm font-semibold text-zinc-900 dark:text-white">{{ $title }}</h2>
        <p class="truncate text-xs text-zinc-500 dark:text-zinc-400">
            @if ($conversation->isDirect())
                {{ $online ? __('Online') : __('Direct message') }}
            @else
                {{ collect([$conversation->scopeLabel(), $conversation->topic])->filter()->implode(' · ') }}
            @endif
        </p>
    </div>
    <flux:dropdown position="bottom" align="end">
        <flux:button size="sm" variant="ghost" square icon="ellipsis-horizontal" :aria-label="__('Conversation options')" />
        <flux:menu>
            <flux:menu.item icon="bookmark" wire:click="toggleState('pin')">{{ $myState?->pinned_at ? __('Unpin conversation') : __('Pin conversation') }}</flux:menu.item>
            <flux:menu.item icon="bell-slash" wire:click="toggleState('mute')">{{ $myState?->muted_at ? __('Turn notifications on') : __('Mute notifications') }}</flux:menu.item>
            <flux:menu.item icon="archive-box" wire:click="toggleState('archive')">{{ $myState?->archived_at ? __('Restore from archive') : __('Archive for me') }}</flux:menu.item>
            @if ($canManage && $conversation->type->isChannel())
                <flux:menu.separator />
                <flux:menu.item icon="pencil-square" wire:click="openChannelForm">{{ __('Edit channel') }}</flux:menu.item>
            @endif
            @if ($canArchive)
                <flux:menu.item icon="archive-box-arrow-down" wire:click="archiveChannel">{{ $conversation->isArchived() ? __('Reopen channel') : __('Archive channel for everyone') }}</flux:menu.item>
            @endif
        </flux:menu>
    </flux:dropdown>
    <flux:modal.trigger name="msg-info">
        <flux:button size="sm" variant="ghost" square icon="information-circle" :aria-label="__('Conversation details')" />
    </flux:modal.trigger>
</header>

@if ($conversation->isArchived())
    <div class="border-b border-zinc-200 bg-zinc-50 px-4 py-2 text-xs text-zinc-600 dark:border-zinc-800 dark:bg-zinc-900 dark:text-zinc-400">{{ __('This channel is archived. Its history stays readable.') }}</div>
@endif

<div class="min-h-0 flex-1 overflow-y-auto" x-data="messageThread(@js($focusMessage))" x-on:message-sent.window="toBottom()">
    <ol class="mx-auto max-w-3xl space-y-1 px-3 py-4 sm:px-4" aria-live="polite" aria-label="{{ __('Messages') }}">
        @if ($hasOlder)
            <li class="flex justify-center pb-2">
                <flux:button size="xs" variant="ghost" icon="arrow-up" wire:click="loadOlder">{{ __('Load earlier messages') }}</flux:button>
            </li>
        @endif
        @forelse ($messages as $message)
            @include('livewire.messages.partials.message')
        @empty
            <li><x-ui.empty-state icon="chat-bubble-oval-left" :heading="__('No messages yet')" :description="$canPost ? __('Write the first message below.') : null" /></li>
        @endforelse
    </ol>
</div>

<div class="h-5 shrink-0 px-4 text-xs text-zinc-500 dark:text-zinc-400" role="status" aria-live="polite">
    @if ($typing)
        <span class="inline-flex items-center gap-1.5">
            <span class="ai-typing" aria-hidden="true"><span></span><span></span><span></span></span>
            {{ count($typing) === 1 ? __(':name is typing…', ['name' => $typing[0]]) : __(':count people are typing…', ['count' => count($typing)]) }}
        </span>
    @endif
</div>

@if ($canPost)
    @include('livewire.messages.partials.composer')
@else
    <div class="shrink-0 border-t border-zinc-200 px-4 py-3 text-center text-sm text-zinc-500 dark:border-zinc-800 dark:text-zinc-400">
        @if ($conversation->isArchived())
            {{ __('This channel is archived.') }}
        @elseif ($conversation->kind?->managersOnly())
            {{ __('Only channel managers can post announcements here.') }}
        @else
            {{ __('You can read this conversation but can no longer send messages in it.') }}
        @endif
    </div>
@endif
