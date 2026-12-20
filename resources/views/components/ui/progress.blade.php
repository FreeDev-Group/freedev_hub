{{-- Progress bar 0–100 with an accessible label. A null value means "nothing to measure yet". --}}
@props(['value', 'label' => null, 'tone' => 'accent'])

<div {{ $attributes->class('flex items-center gap-3') }}>
    <div class="h-1.5 w-full min-w-16 overflow-hidden rounded-full bg-zinc-200 dark:bg-zinc-700" role="progressbar"
        aria-valuemin="0" aria-valuemax="100" @if ($value !== null) aria-valuenow="{{ $value }}" @endif aria-label="{{ $label ?? __('Progress') }}">
        @if ($value !== null)
            <div @class(['h-full rounded-full', 'bg-accent' => $tone === 'accent', 'bg-emerald-500' => $tone === 'success']) style="width: {{ max(0, min(100, $value)) }}%"></div>
        @endif
    </div>
    <span class="w-10 shrink-0 text-end text-xs font-medium tabular-nums text-zinc-600 dark:text-zinc-300">{{ $value === null ? '—' : $value.'%' }}</span>
</div>
