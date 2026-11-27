{{-- Meaningful empty state: explain what will appear here and how. --}}
@props(['icon' => 'inbox', 'heading', 'description' => null])

<div {{ $attributes->class('flex flex-col items-center justify-center px-6 py-12 text-center') }}>
    <div class="mb-4 flex size-10 items-center justify-center rounded-lg border border-zinc-200 bg-zinc-50 dark:border-zinc-700 dark:bg-zinc-800">
        <flux:icon :icon="$icon" variant="outline" class="size-5 text-zinc-500 dark:text-zinc-400" />
    </div>

    <flux:heading level="3">{{ $heading }}</flux:heading>

    @if ($description)
        <flux:text class="mt-1 max-w-sm">{{ $description }}</flux:text>
    @endif

    @if ($slot->isNotEmpty())
        <div class="mt-5 flex flex-wrap items-center justify-center gap-2">{{ $slot }}</div>
    @endif
</div>
