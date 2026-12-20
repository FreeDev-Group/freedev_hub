<x-settings-layout :heading="__('Profile')" :description="__('Your name, email address, language and time zone.')">
    <form wire:submit="save" class="flex flex-col gap-5">
        <flux:input wire:model="name" :label="__('Name')" type="text" required autocomplete="name" />
        <flux:input wire:model="email" :label="__('Email address')" type="email" required autocomplete="email" />

        <flux:select wire:model="locale" :label="__('Language')">
            @foreach ($locales as $option)
                <flux:select.option :value="$option->value">{{ $option->label() }}</flux:select.option>
            @endforeach
        </flux:select>

        <flux:select wire:model="timezone" :label="__('Time zone')" :description="__('Meeting times are shown in this time zone.')">
            <flux:select.option value="">{{ __('Platform default (:zone)', ['zone' => config('app.timezone')]) }}</flux:select.option>
            @foreach ($timezones as $zone)
                <flux:select.option :value="$zone">{{ $zone }}</flux:select.option>
            @endforeach
        </flux:select>

        <div class="flex items-center gap-4">
            <flux:button variant="primary" type="submit">{{ __('Save') }}</flux:button>
            <x-ui.action-message on="profile-updated" />
        </div>
    </form>
</x-settings-layout>
