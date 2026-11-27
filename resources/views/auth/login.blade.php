<x-layouts::auth :title="__('Log in')">
    <div class="mb-6">
        <flux:heading size="lg" level="1">{{ __('Sign in to your account') }}</flux:heading>
        <flux:text class="mt-1">{{ __('Use the credentials provided by your administrator.') }}</flux:text>
    </div>

    @if (session('status'))
        <flux:callout variant="success" icon="check-circle" class="mb-4" :heading="session('status')" />
    @endif

    <form method="POST" action="{{ route('login.store') }}" class="flex flex-col gap-5">
        @csrf

        <flux:input name="email" :label="__('Email address')" type="email" :value="old('email')" required autofocus autocomplete="email" placeholder="you@freedev.dev" />

        <div class="relative">
            <flux:input name="password" :label="__('Password')" type="password" required autocomplete="current-password" viewable />

            @if (Route::has('password.request'))
                <flux:link class="absolute end-0 top-0 text-sm" :href="route('password.request')">{{ __('Forgot password?') }}</flux:link>
            @endif
        </div>

        <flux:checkbox name="remember" :label="__('Remember me')" :checked="old('remember')" />

        <flux:button variant="primary" type="submit" class="w-full" data-test="login-button">{{ __('Log in') }}</flux:button>
    </form>
</x-layouts::auth>
