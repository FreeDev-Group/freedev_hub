@php($color = \App\Services\CalendarEvents::colors()[$event['type']])
<a href="{{ $event['url'] }}" wire:navigate
   title="{{ $event['title'] }}{{ $event['subtitle'] ? ' — '.$event['subtitle'] : '' }}"
   @class([
       'group flex min-w-0 items-center gap-1.5 rounded px-1.5 hover:bg-zinc-100 dark:hover:bg-zinc-800',
       'py-0.5 text-xs' => $compact,
       'py-1 text-sm' => ! $compact,
       'opacity-60' => $event['done'],
   ])>
    <span class="size-2 shrink-0 rounded-full {{ $color }}" aria-hidden="true"></span>
    <span @class([
        'truncate',
        'text-zinc-800 dark:text-zinc-200' => ! ($compact && $event['overdue']),
        'font-medium text-red-600 dark:text-red-400' => $compact && $event['overdue'],
        'line-through' => $event['done'],
    ])>{{ $event['title'] }}</span>
    @unless ($compact)
        @if ($event['subtitle'])<span class="truncate text-xs text-zinc-500 dark:text-zinc-400">{{ $event['subtitle'] }}</span>@endif
        <span class="sr-only">({{ \App\Services\CalendarEvents::types()[$event['type']] }})</span>
    @endunless
    @if ($event['overdue'])
        <span class="sr-only">({{ __('Overdue') }})</span>
    @endif
    @if ($event['overdue'] && ! $compact)
        <flux:badge size="sm" color="red" class="ms-auto shrink-0">{{ __('Overdue') }}</flux:badge>
    @endif
</a>
