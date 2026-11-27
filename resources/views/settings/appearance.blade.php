<x-layouts::app :title="__('Appearance')">
    <x-settings-layout :heading="__('Appearance')" :description="__('Choose how FreeDev Hub looks on this device.')">
        <flux:radio.group x-data variant="segmented" x-model="$flux.appearance" :label="__('Theme')">
            <flux:radio value="light" icon="sun">{{ __('Light') }}</flux:radio>
            <flux:radio value="dark" icon="moon">{{ __('Dark') }}</flux:radio>
            <flux:radio value="system" icon="computer-desktop">{{ __('System') }}</flux:radio>
        </flux:radio.group>
    </x-settings-layout>
</x-layouts::app>
