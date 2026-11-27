<div>
    <x-ui.page-header :heading="__('Weekly reports')" :description="__('Share what you did, what comes next and what is blocking you.')" />

    @unless ($hasMentor)
        <flux:callout icon="information-circle" variant="secondary" class="mb-6" :text="__('You do not have a mentor yet. Your reports are saved and will be visible to your mentor once assigned.')" />
    @endunless

    <div class="grid gap-6 lg:grid-cols-5">
        <x-ui.panel class="lg:col-span-3" :heading="__('Week of :date', ['date' => $week->isoFormat('ll')])" :description="$current ? ($current->isReviewed() ? __('Reviewed by your mentor.') : __('Submitted — you can edit it until your mentor reviews it.')) : __('Not submitted yet.')">
            @if ($current?->isReviewed())
                @include('partials.weekly-report', ['report' => $current])
            @else
                <form wire:submit="save" class="flex flex-col gap-5">
                    <flux:textarea wire:model="accomplishments" :label="__('Accomplishments')" :description="__('What did you complete or learn this week?')" rows="4" required />
                    <flux:textarea wire:model="next_steps" :label="__('Next steps')" :badge="__('Optional')" rows="3" />
                    <flux:textarea wire:model="blockers" :label="__('Blockers')" :badge="__('Optional')" :description="__('Anything preventing you from progressing. Your mentor will see it.')" rows="2" />

                    <div>
                        <flux:button variant="primary" type="submit">{{ $current ? __('Update report') : __('Submit report') }}</flux:button>
                    </div>
                </form>
            @endif
        </x-ui.panel>

        <x-ui.panel class="lg:col-span-2" :heading="__('Previous weeks')" :padded="false">
            @if ($past->isEmpty())
                <x-ui.empty-state icon="document-text" :heading="__('No previous reports')" :description="__('Past reports and your mentor’s feedback will be listed here.')" />
            @else
                <ul class="divide-y divide-zinc-100 dark:divide-zinc-800">
                    @foreach ($past as $report)
                        <li class="px-5 py-4" wire:key="past-{{ $report->id }}">
                            @include('partials.weekly-report', ['report' => $report])
                        </li>
                    @endforeach
                </ul>
                <x-ui.pagination :paginator="$past" />
            @endif
        </x-ui.panel>
    </div>
</div>
