<div wire:poll.30s.visible>
    @if ($available)
        <flux:tooltip :content="__('Messages')" position="bottom">
            <flux:button size="sm" variant="ghost" square class="relative" :href="route('messages.index')" wire:navigate
                :aria-label="$unread ? trans_choice('Messages, :count unread conversation|Messages, :count unread conversations', $unread, ['count' => $unread]) : __('Messages')">
                <flux:icon.chat-bubble-left-right variant="outline" class="size-5" />
                @if ($unread)
                    <span class="absolute -end-0.5 -top-0.5 flex h-4 min-w-4 items-center justify-center rounded-full bg-accent px-1 text-[10px] font-semibold leading-none text-accent-foreground" data-messages-unread>{{ $unread > 99 ? '99+' : $unread }}</span>
                @endif
            </flux:button>
        </flux:tooltip>
    @endif
</div>
