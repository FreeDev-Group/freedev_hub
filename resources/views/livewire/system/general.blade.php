<div>
    <x-ui.page-header :heading="__('General settings')" :description="__('Branding, language, account invitations and maintenance.')" :breadcrumbs="[__('System') => route('system.dashboard'), __('General settings') => null]">
        <x-slot:actions>
            @if ($canRevert)
                <flux:modal.trigger name="confirm-general-revert">
                    <flux:button size="sm" variant="ghost" icon="arrow-uturn-left">{{ __('Revert last change') }}</flux:button>
                </flux:modal.trigger>
            @endif
        </x-slot:actions>
    </x-ui.page-header>

    <form wire:submit="save" class="max-w-3xl space-y-6">
        <x-ui.panel :heading="__('Branding')">
            <div class="space-y-5">
                <flux:input wire:model="app_name" :label="__('Application name')" :placeholder="$envName" :description="__('Leave empty to use the server default.')" />
                <div class="flex items-center gap-4">
                    <x-app-logo size="size-12" />
                    <div class="flex-1 space-y-2">
                        <flux:input type="file" wire:model="logo" :label="__('Logo')" accept="image/png,image/jpeg,image/webp" :description="__('PNG, JPG or WebP, square, up to 1 MB.')" />
                        @if ($hasLogo)
                            <flux:checkbox wire:model="remove_logo" :label="__('Remove the current logo')" />
                        @endif
                    </div>
                </div>
                <flux:error name="logo" />
            </div>
        </x-ui.panel>

        <x-ui.panel :heading="__('Language and time')">
            <div class="grid gap-5 sm:grid-cols-2">
                <flux:select wire:model="default_locale" :label="__('Default language')" :description="__('Used when a user has no language preference.')">
                    <flux:select.option value="">{{ __('Server default') }}</flux:select.option>
                    @foreach ($locales as $option)
                        <flux:select.option :value="$option->value">{{ $option->label() }}</flux:select.option>
                    @endforeach
                </flux:select>
                <flux:select wire:model="timezone" :label="__('Timezone')">
                    <flux:select.option value="">{{ __('Server default') }}</flux:select.option>
                    @foreach ($timezones as $zone)
                        <flux:select.option :value="$zone">{{ $zone }}</flux:select.option>
                    @endforeach
                </flux:select>
            </div>
            <flux:error name="general.default_locale" />
            <flux:error name="general.timezone" />
            <flux:text size="sm" class="mt-3">{{ __('Dates are stored in the application timezone. Set it before going live: changing it later shifts how existing timestamps are displayed.') }}</flux:text>
        </x-ui.panel>

        <x-ui.panel :heading="__('Registration and invitations')">
            <div class="space-y-5">
                <flux:text size="sm">{{ __('Public registration is disabled: accounts are created by administrators.') }}</flux:text>
                <flux:checkbox wire:model="invitations_enabled" :label="__('Send the invitation email automatically when an account is created')" :description="__('New accounts stay pending until the person chooses a password from the invitation. When disabled, send invitations from the Users list.')" />
                <div class="grid gap-5 sm:grid-cols-2">
                    <div>
                        <flux:input wire:model="invitation_expiry_hours" type="number" min="1" max="168" :label="__('Invitation validity (hours)')" placeholder="24" />
                        <flux:error name="general.invitation_expiry_hours" />
                    </div>
                    <div>
                        <flux:input wire:model="password_link_expiry" type="number" min="15" max="10080" :label="__('Password reset link validity (minutes)')" :placeholder="(string) config('auth.passwords.users.expire')" />
                        <flux:error name="general.password_link_expiry" />
                    </div>
                </div>
            </div>
        </x-ui.panel>

        <x-ui.panel :heading="__('Maintenance')">
            <div class="space-y-5">
                <flux:checkbox wire:model="maintenance_enabled" :label="__('Maintenance mode')" :description="__('Everyone except super administrators sees the maintenance page. Data is not affected.')" />
                <flux:textarea wire:model="maintenance_message" :label="__('Message')" rows="2" />
                <flux:error name="general.maintenance_message" />
            </div>
        </x-ui.panel>

        <div class="flex justify-end">
            <flux:button variant="primary" type="submit">{{ __('Save settings') }}</flux:button>
        </div>
    </form>

    <x-ui.confirm-dialog name="confirm-general-revert" :heading="__('Revert the last change?')" :description="__('Each setting returns to the value it had before the last save.')">
        <flux:button variant="primary" wire:click="revert" x-on:click="$flux.modals().close()">{{ __('Revert') }}</flux:button>
    </x-ui.confirm-dialog>
</div>
