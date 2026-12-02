<x-settings-layout :heading="__('Two-factor authentication')" :description="__('Protect your account with a code from an authenticator app.')">
    <div class="space-y-5">
        @if (session('status-two-factor'))
            <flux:callout variant="warning" icon="shield-exclamation" :heading="session('status-two-factor')" />
        @endif

        @if ($enabled)
            <div class="flex items-center gap-2">
                <flux:badge color="green" icon="shield-check">{{ __('Enabled') }}</flux:badge>
                @if ($mandatory)
                    <flux:text size="sm">{{ __('Required for super administrators.') }}</flux:text>
                @endif
            </div>

            @if ($recoveryCodes)
                <div>
                    <flux:text class="mb-2">{{ __('Store these recovery codes in a password manager. Each code can be used once.') }}</flux:text>
                    <div class="grid gap-1 rounded-lg bg-zinc-100 p-4 font-mono text-sm dark:bg-zinc-800">
                        @foreach ($recoveryCodes as $recovery)
                            <div>{{ $recovery }}</div>
                        @endforeach
                    </div>
                </div>
            @endif

            <div class="flex flex-wrap gap-2">
                @if ($mandatory)
                    <flux:button variant="primary" icon="cog-6-tooth" :href="route('system.dashboard')">{{ __('Continue to System Administration') }}</flux:button>
                @endif
                <flux:button wire:click="regenerate">{{ __('Regenerate recovery codes') }}</flux:button>
                @unless ($mandatory)
                    <flux:modal.trigger name="confirm-2fa-disable">
                        <flux:button variant="danger">{{ __('Disable') }}</flux:button>
                    </flux:modal.trigger>
                @endunless
            </div>

            <x-ui.confirm-dialog name="confirm-2fa-disable" :heading="__('Disable two-factor authentication?')" :description="__('Your account will be protected by your password only.')">
                <flux:button variant="danger" wire:click="disable">{{ __('Disable') }}</flux:button>
            </x-ui.confirm-dialog>
        @elseif ($pending)
            <flux:text>{{ __('Scan this QR code with your authenticator app, then enter the 6-digit code to finish.') }}</flux:text>
            <div class="inline-block rounded-lg bg-white p-3">{!! $qrCode !!}</div>
            <div>
                <flux:text size="sm">{{ __('Setup key') }}</flux:text>
                <code class="font-mono text-sm">{{ $setupKey }}</code>
            </div>
            <form wire:submit="confirm" class="flex flex-col gap-3 sm:flex-row sm:items-start">
                <flux:input wire:model="code" :label="__('Authentication code')" inputmode="numeric" autocomplete="one-time-code" maxlength="7" required class="sm:max-w-48" />
                <flux:button variant="primary" type="submit" class="sm:mt-6">{{ __('Confirm') }}</flux:button>
            </form>
        @else
            @if ($unreadable)
                <flux:callout variant="warning" icon="exclamation-triangle" :heading="__('Your previous setup can no longer be read. Start again to get a new QR code.')" />
            @endif
            <flux:text>{{ $mandatory ? __('Super administrators must enable two-factor authentication before accessing System Administration.') : __('Add a second step to your sign-in with an authenticator app.') }}</flux:text>
            <flux:button variant="primary" icon="shield-check" wire:click="enable">{{ __('Enable two-factor authentication') }}</flux:button>
        @endif
        @unless ($pending)
            <flux:error name="code" />
        @endunless
    </div>
</x-settings-layout>
