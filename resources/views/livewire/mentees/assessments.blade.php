<x-ui.panel :heading="__('Initial assessments')" :description="__('Baseline levels recorded by the mentor, compared with later assessments.')" :padded="false">
    @if ($canCreate)
        <x-slot:actions>
            <flux:button size="sm" icon="plus" wire:click="start">{{ $hasDraft ? __('Continue draft') : __('New initial assessment') }}</flux:button>
        </x-slot:actions>
    @endif

    @if ($assessments->isEmpty())
        <x-ui.empty-state icon="clipboard-document-list" :heading="__('No initial assessment yet')"
            :description="__('The mentor records the starting level of the mentee on each criterion, with evidence and recommendations.')" />
    @else
        <ul class="divide-y divide-zinc-100 dark:divide-zinc-800">
            @foreach ($assessments as $assessment)
                <li class="flex items-center gap-4 px-5 py-3.5" wire:key="assessment-{{ $assessment->id }}">
                    <div class="min-w-0 flex-1">
                        <a href="{{ route('assessments.show', $assessment) }}" wire:navigate class="font-medium text-zinc-900 hover:underline dark:text-white">
                            {{ __('Assessment of :date', ['date' => $assessment->assessed_on->isoFormat('ll')]) }}
                        </a>
                        <flux:text size="sm" class="mt-0.5">{{ $assessment->assessor->name }}</flux:text>
                    </div>
                    @if ($assessment->id === $baselineId)
                        <flux:badge size="sm" color="violet">{{ __('Baseline') }}</flux:badge>
                    @endif
                    <x-ui.badge :value="$assessment->status" />
                </li>
            @endforeach
        </ul>
    @endif
</x-ui.panel>
