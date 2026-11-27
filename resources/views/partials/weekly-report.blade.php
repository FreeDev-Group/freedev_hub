{{-- Read-only weekly report body, shared by mentor and mentee views. --}}
<div class="flex flex-wrap items-center gap-2">
    <span class="font-medium text-zinc-900 dark:text-white">{{ __('Week of :date', ['date' => $report->week_start->isoFormat('ll')]) }}</span>
    @if ($report->isReviewed())
        <flux:badge size="sm" color="green">{{ __('Reviewed') }}</flux:badge>
    @else
        <flux:badge size="sm" color="amber">{{ __('Awaiting feedback') }}</flux:badge>
    @endif
    @if ($report->blockers)
        <flux:badge size="sm" color="red" icon="exclamation-triangle">{{ __('Blocker reported') }}</flux:badge>
    @endif
</div>

<dl class="mt-3 grid gap-3 text-sm">
    <div>
        <dt class="text-xs font-medium text-zinc-500 dark:text-zinc-400">{{ __('Accomplishments') }}</dt>
        <dd class="mt-0.5 whitespace-pre-line text-zinc-700 dark:text-zinc-300">{{ $report->accomplishments }}</dd>
    </div>
    @if ($report->next_steps)
        <div>
            <dt class="text-xs font-medium text-zinc-500 dark:text-zinc-400">{{ __('Next steps') }}</dt>
            <dd class="mt-0.5 whitespace-pre-line text-zinc-700 dark:text-zinc-300">{{ $report->next_steps }}</dd>
        </div>
    @endif
    @if ($report->blockers)
        <div>
            <dt class="text-xs font-medium text-zinc-500 dark:text-zinc-400">{{ __('Blockers') }}</dt>
            <dd class="mt-0.5 whitespace-pre-line text-zinc-700 dark:text-zinc-300">{{ $report->blockers }}</dd>
        </div>
    @endif
</dl>

@if ($report->isReviewed())
    <div class="mt-3 rounded-lg border border-zinc-200 bg-zinc-50 px-4 py-3 text-sm dark:border-zinc-700 dark:bg-zinc-800/50">
        <div class="text-xs font-medium text-zinc-500 dark:text-zinc-400">
            {{ __('Feedback from :name', ['name' => $report->reviewer?->name ?? __('mentor')]) }} · {{ $report->reviewed_at->isoFormat('ll') }}
        </div>
        <p class="mt-1 whitespace-pre-line text-zinc-700 dark:text-zinc-300">{{ $report->mentor_feedback }}</p>
    </div>
@endif
