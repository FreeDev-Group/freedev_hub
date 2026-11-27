<x-settings-layout :heading="__('Password')" :description="__('Use a long, unique password to keep your account secure.')">
    <form wire:submit="save" class="flex flex-col gap-5">
        <flux:input wire:model="current_password" :label="__('Current password')" type="password" required autocomplete="current-password" viewable />
        <flux:input wire:model="password" :label="__('New password')" type="password" required autocomplete="new-password" viewable />
        <flux:input wire:model="password_confirmation" :label="__('Confirm password')" type="password" required autocomplete="new-password" viewable />

        <div class="flex items-center gap-4">
            <flux:button variant="primary" type="submit">{{ __('Update password') }}</flux:button>
            <x-ui.action-message on="password-updated" />
        </div>
    </form>
</x-settings-layout>
