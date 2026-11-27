<div>
    <x-ui.page-header :heading="__('Feature management')" :description="__('Turn optional modules on or off. Disabling a module hides and blocks it everywhere; its data is preserved.')" :breadcrumbs="[__('System') => route('system.dashboard'), __('Feature management') => null]" />

    <x-ui.panel :padded="false" class="max-w-3xl">
        <ul class="divide-y divide-zinc-100 dark:divide-zinc-800">
            @foreach ($features as ['feature' => $feature, 'enabled' => $enabled])
                <li class="flex items-center gap-4 px-5 py-4" wire:key="feature-{{ $feature->value }}">
                    <div class="min-w-0 flex-1">
                        <div class="font-medium text-zinc-900 dark:text-white">{{ $feature->label() }}</div>
                        <flux:text size="sm">{{ $feature->description() }}</flux:text>
                    </div>
                    <flux:badge size="sm" :color="$enabled ? 'green' : 'zinc'">{{ $enabled ? __('Enabled') : __('Disabled') }}</flux:badge>
                    <flux:button size="sm" wire:click="toggle('{{ $feature->value }}')">{{ $enabled ? __('Disable') : __('Enable') }}</flux:button>
                </li>
            @endforeach
        </ul>
    </x-ui.panel>
    <flux:text size="sm" class="mt-4">{{ __('Projects, reviews and evaluations are core workflows and cannot be disabled.') }}</flux:text>
</div>
