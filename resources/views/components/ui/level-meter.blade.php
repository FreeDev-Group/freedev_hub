{{-- Competency level 0–4 as four segments plus label. --}}
@props(['level'])

<div {{ $attributes->class('flex items-center gap-3') }}>
    <div class="flex gap-1" role="img" aria-label="{{ __('Level :value of :max', ['value' => $level->value, 'max' => \App\Enums\CompetencyLevel::max()->value]) }}">
        @for ($i = 1; $i <= \App\Enums\CompetencyLevel::max()->value; $i++)
            <span @class(['h-1.5 w-5 rounded-full', 'bg-accent' => $i <= $level->value, 'bg-zinc-200 dark:bg-zinc-700' => $i > $level->value])></span>
        @endfor
    </div>
    <span class="whitespace-nowrap text-xs font-medium text-zinc-700 dark:text-zinc-300">{{ $level->value }} · {{ $level->label() }}</span>
</div>
