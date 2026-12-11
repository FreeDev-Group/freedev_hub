{{-- Lightweight polling (paused while the tab is hidden) keeps the counter current. --}}
<div wire:poll.30s.visible>
    <flux:dropdown position="bottom" align="end">
        <flux:button variant="ghost" size="sm" square class="relative" :aria-label="$unread ? trans_choice('Notifications, :count unread|Notifications, :count unread', $unread) : __('Notifications')">
                <flux:icon.bell variant="outline" class="size-5" />
                @if ($unread)
                    <span class="absolute -end-0.5 -top-0.5 flex h-4 min-w-4 items-center justify-center rounded-full bg-accent px-1 text-[10px] font-semibold leading-none text-white">{{ $unread > 99 ? '99+' : $unread }}</span>
                @endif
        </flux:button>

        <flux:menu class="w-[min(24rem,calc(100vw-2rem))] !p-0">
            <div class="flex items-center justify-between border-b border-zinc-200 px-4 py-2.5 dark:border-zinc-700">
                <div class="flex items-center gap-2">
                    <flux:heading>{{ __('Notifications') }}</flux:heading>
                    @if ($actionRequired)
                        <a href="{{ route('notifications.index', ['filter' => 'action']) }}" wire:navigate><flux:badge size="sm" color="amber">{{ trans_choice(':count to act on|:count to act on', $actionRequired) }}</flux:badge></a>
                    @endif
                </div>
                @if ($unread)
                    <flux:button variant="ghost" size="xs" wire:click="markAllRead">{{ __('Mark all as read') }}</flux:button>
                @endif
            </div>

            @if ($latest->isEmpty())
                <div class="px-4 py-8 text-center">
                    <flux:text>{{ __('You are all caught up.') }}</flux:text>
                </div>
            @else
                <div class="max-h-96 divide-y divide-zinc-100 overflow-y-auto dark:divide-zinc-800">
                    @foreach ($latest as $notification)
                        @include('partials.notification-row', ['notification' => $notification])
                    @endforeach
                </div>
            @endif

            <div class="flex items-center justify-between border-t border-zinc-200 px-4 py-2 dark:border-zinc-700">
                <flux:link :href="route('notifications.index')" wire:navigate class="text-sm">{{ __('View all') }}</flux:link>
                <flux:link :href="route('settings.notifications')" wire:navigate variant="subtle" class="text-sm">{{ __('Preferences') }}</flux:link>
            </div>
        </flux:menu>
    </flux:dropdown>
</div>
