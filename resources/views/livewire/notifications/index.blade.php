<div>
    <x-ui.page-header :heading="__('Notifications')" :description="__('Assignments, review decisions, evaluations and deadline reminders.')">
        <x-slot:actions>
            <flux:button variant="ghost" icon="adjustments-horizontal" :href="route('settings.notifications')" wire:navigate>{{ __('Preferences') }}</flux:button>
            @if ($unreadCount)
                <flux:button icon="check" wire:click="markAllRead">{{ __('Mark all as read') }}</flux:button>
            @endif
        </x-slot:actions>
    </x-ui.page-header>

    <x-ui.panel :padded="false">
        <x-ui.toolbar>
            <flux:radio.group wire:model.live="filter" variant="segmented" size="sm" class="w-fit" :aria-label="__('Filter')">
                <flux:radio value="all" :label="__('All')" />
                <flux:radio value="unread" :label="__('Unread (:count)', ['count' => $unreadCount])" />
            </flux:radio.group>
            <flux:select wire:model.live="kind" class="sm:max-w-56" :aria-label="__('Type')">
                <flux:select.option value="">{{ __('All types') }}</flux:select.option>
                @foreach ($kinds as $option)
                    <flux:select.option :value="$option->value">{{ $option->label() }}</flux:select.option>
                @endforeach
            </flux:select>
        </x-ui.toolbar>

        @if ($notifications->isEmpty())
            <x-ui.empty-state icon="bell" :heading="$filter === 'unread' ? __('No unread notifications') : __('No notifications yet')" :description="__('You will be notified about assignments, reviews, evaluations and upcoming deadlines.')" />
        @else
            <div class="divide-y divide-zinc-100 dark:divide-zinc-800" wire:loading.class="opacity-60">
                @foreach ($notifications as $notification)
                    <div class="flex items-center" wire:key="notification-{{ $notification->id }}">
                        <div class="min-w-0 flex-1">@include('partials.notification-row', ['notification' => $notification])</div>
                        @if ($notification->unread())
                            <flux:button variant="ghost" size="xs" class="me-3" wire:click="markRead('{{ $notification->id }}')">{{ __('Mark as read') }}</flux:button>
                        @endif
                    </div>
                @endforeach
            </div>

            <x-ui.pagination :paginator="$notifications" />
        @endif
    </x-ui.panel>
</div>
