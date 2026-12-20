<div>
    <x-ui.panel :heading="__('Development plans')" :description="__('Progress counts validated work and mentor assessments only.')" :padded="false">
        @if ($canCreate)
            <x-slot:actions>
                <flux:modal.trigger name="new-plan"><flux:button size="sm" icon="plus">{{ __('New plan') }}</flux:button></flux:modal.trigger>
            </x-slot:actions>
        @endif

        @if ($plans->isEmpty())
            <x-ui.empty-state icon="map" :heading="__('No development plan yet')" :description="__('The mentor builds a plan from existing goals, competencies, training and projects.')" />
        @else
            <ul class="divide-y divide-zinc-100 dark:divide-zinc-800">
                @foreach ($plans as $plan)
                    <li class="flex flex-col gap-2 px-5 py-3.5 sm:flex-row sm:items-center sm:gap-4" wire:key="plan-{{ $plan->id }}">
                        <div class="min-w-0 flex-1">
                            <a href="{{ route('plans.show', $plan) }}" wire:navigate class="font-medium text-zinc-900 hover:underline dark:text-white">{{ $plan->title }}</a>
                            <flux:text size="sm" class="mt-0.5">
                                {{ $plan->target_on ? __('Target :date', ['date' => $plan->target_on->isoFormat('ll')]) : __('No target date') }}
                            </flux:text>
                        </div>
                        <x-ui.progress class="sm:w-40" :value="$progress[$plan->id]['percent']" :label="__('Validated progress')" />
                        <x-ui.badge :value="$plan->status" />
                    </li>
                @endforeach
            </ul>
        @endif
    </x-ui.panel>

    @if ($canCreate)
        <flux:modal name="new-plan" class="w-full max-w-md">
            <form wire:submit="create" class="space-y-5">
                <flux:heading size="lg">{{ __('New development plan') }}</flux:heading>
                <flux:input wire:model="title" :label="__('Title')" required />
                <flux:text size="sm">{{ __('The plan starts as a draft: the mentee sees it once you activate it.') }}</flux:text>
                <div class="flex justify-end gap-2">
                    <flux:modal.close><flux:button variant="ghost">{{ __('Cancel') }}</flux:button></flux:modal.close>
                    <flux:button variant="primary" type="submit">{{ __('Create draft') }}</flux:button>
                </div>
            </form>
        </flux:modal>
    @endif
</div>
