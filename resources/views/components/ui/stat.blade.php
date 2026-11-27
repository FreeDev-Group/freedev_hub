{{-- Compact metric. Keep rows of stats short (3–4 max). --}}
@props(['label', 'value', 'hint' => null, 'icon' => null])

<div {{ $attributes->class('rounded-xl border border-zinc-200 bg-white px-5 py-4 dark:border-zinc-800 dark:bg-zinc-900') }}>
    <div class="flex items-center justify-between gap-2">
        <flux:text size="sm" class="font-medium">{{ $label }}</flux:text>
        @if ($icon)
            <flux:icon :icon="$icon" variant="micro" class="text-zinc-400" />
        @endif
    </div>
    <div class="mt-2 text-2xl font-semibold tabular-nums tracking-tight text-zinc-900 dark:text-white">{{ $value }}</div>
    @if ($hint)
        <flux:text size="sm" class="mt-1">{{ $hint }}</flux:text>
    @endif
</div>
