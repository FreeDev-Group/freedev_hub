{{-- One notification linking to its record; $notification is a DatabaseNotification. --}}
@php($kind = \App\Enums\NotificationType::tryFrom($notification->data['kind'] ?? ''))
<a href="{{ route('notifications.open', $notification->id) }}" class="flex gap-3 px-4 py-3 hover:bg-zinc-50 dark:hover:bg-zinc-800/50">
    <span class="mt-0.5 flex size-7 shrink-0 items-center justify-center rounded-md border border-zinc-200 bg-white dark:border-zinc-700 dark:bg-zinc-800">
        <flux:icon :name="$kind?->icon() ?? 'bell'" variant="micro" class="text-zinc-500 dark:text-zinc-400" />
    </span>
    <span class="min-w-0 flex-1">
        <span class="flex items-center gap-2">
            <span @class(['truncate text-sm', 'font-medium text-zinc-900 dark:text-white' => $notification->unread(), 'text-zinc-600 dark:text-zinc-400' => $notification->read()])>{{ $notification->data['title'] ?? '' }}</span>
            @if ($notification->unread())
                <span class="size-1.5 shrink-0 rounded-full bg-accent" aria-label="{{ __('Unread') }}"></span>
            @endif
        </span>
        <span class="mt-0.5 block text-xs text-zinc-500 dark:text-zinc-400">{{ $notification->data['body'] ?? '' }}</span>
        <span class="mt-0.5 block text-xs text-zinc-400 dark:text-zinc-500">{{ $notification->created_at->diffForHumans() }}</span>
    </span>
</a>
