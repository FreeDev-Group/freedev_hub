<x-layouts::auth :title="__('Two-factor authentication')">
    <div x-data="{ recovery: {{ $errors->has('recovery_code') ? 'true' : 'false' }} }">
        <div class="mb-6">
            <flux:heading size="lg" level="1">{{ __('Two-factor authentication') }}</flux:heading>
            <flux:text class="mt-1" x-show="! recovery">{{ __('Enter the 6-digit code from your authenticator app.') }}</flux:text>
            <flux:text class="mt-1" x-show="recovery" x-cloak>{{ __('Enter one of your emergency recovery codes.') }}</flux:text>
        </div>

        <form method="POST" action="{{ route('two-factor.login.store') }}" class="flex flex-col gap-5">
            @csrf
            <div x-show="! recovery">
                <flux:input name="code" :label="__('Authentication code')" inputmode="numeric" autocomplete="one-time-code" autofocus x-bind:disabled="recovery" />
            </div>
            <div x-show="recovery" x-cloak>
                <flux:input name="recovery_code" :label="__('Recovery code')" autocomplete="off" x-bind:disabled="! recovery" />
            </div>
            <flux:button variant="primary" type="submit" class="w-full">{{ __('Continue') }}</flux:button>
            <flux:button variant="ghost" type="button" class="w-full" x-on:click="recovery = ! recovery">
                <span x-show="! recovery">{{ __('Use a recovery code') }}</span>
                <span x-show="recovery" x-cloak>{{ __('Use an authentication code') }}</span>
            </flux:button>
        </form>
    </div>
</x-layouts::auth>
