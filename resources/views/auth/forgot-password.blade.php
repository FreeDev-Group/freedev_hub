<x-layouts::auth :title="__('Forgot password')">
    <div class="mb-6">
        <flux:heading size="lg" level="1">{{ __('Reset your password') }}</flux:heading>
        <flux:text class="mt-1">{{ __('Enter your email and we will send you a reset link.') }}</flux:text>
    </div>

    @if (session('status'))
        <flux:callout variant="success" icon="check-circle" class="mb-4" :heading="session('status')" />
    @endif

    <form method="POST" action="{{ route('password.email') }}" class="flex flex-col gap-5">
        @csrf

        <flux:input name="email" :label="__('Email address')" type="email" :value="old('email')" required autofocus autocomplete="email" />

        <flux:button variant="primary" type="submit" class="w-full">{{ __('Email password reset link') }}</flux:button>
    </form>

    <flux:text class="mt-6 text-center text-sm">
        <flux:link :href="route('login')">{{ __('Back to log in') }}</flux:link>
    </flux:text>
</x-layouts::auth>
