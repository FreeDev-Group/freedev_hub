{{-- Bordered surface with optional header. --}}
@props(['heading' => null, 'description' => null, 'padded' => true])

<section {{ $attributes->class('overflow-hidden rounded-xl border border-zinc-200 bg-white dark:border-zinc-800 dark:bg-zinc-900') }}>
    @if ($heading || isset($actions))
        <header class="flex items-center justify-between gap-4 border-b border-zinc-200 px-5 py-3.5 dark:border-zinc-800">
            <div class="min-w-0">
                @if ($heading)
                    <flux:heading level="2">{{ $heading }}</flux:heading>
                @endif
                @if ($description)
                    <flux:text size="sm" class="mt-0.5">{{ $description }}</flux:text>
                @endif
            </div>
            @isset($actions)
                <div class="flex shrink-0 items-center gap-2">{{ $actions }}</div>
            @endisset
        </header>
    @endif

    <div @class(['p-5' => $padded])>
        {{ $slot }}
    </div>
</section>
