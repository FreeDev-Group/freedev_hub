<div>
    <x-ui.page-header :heading="__('System Administration')" :description="__('Technical configuration, security and platform health.')">
        <x-slot:actions>
            <flux:button icon="heart" :href="route('system.health')" wire:navigate>{{ __('System health') }}</flux:button>
        </x-slot:actions>
    </x-ui.page-header>

    @if ($maintenance)
        <flux:callout variant="warning" icon="wrench-screwdriver" class="mb-6" :heading="__('Maintenance mode is on')" :text="__('Only super administrators can use the platform.')" />
    @endif
    @if ($missingTwoFactor > 0)
        <flux:callout variant="warning" icon="shield-exclamation" class="mb-6" :heading="trans_choice(':count super administrator has not finished two-factor setup.|:count super administrators have not finished two-factor setup.', $missingTwoFactor)" />
    @endif

    <div class="grid grid-cols-2 gap-3 sm:gap-4 lg:grid-cols-4">
        <x-ui.stat :label="__('Mail')" :value="$failedEmails" :hint="$mailer" icon="envelope" />
        <x-ui.stat :label="__('Enabled integrations')" :value="$integrations" icon="puzzle-piece" />
        <x-ui.stat :label="__('Super administrators')" :value="$superAdmins" icon="shield-check" />
        <x-ui.stat :label="__('Published resources')" :value="$publishedResources" icon="book-open" />
    </div>
    <flux:text size="sm" class="mt-2">{{ __('Mail: failed emails in the last 24 hours.') }} @if ($disabledFeatures->isNotEmpty()) {{ __('Disabled modules: :list.', ['list' => $disabledFeatures->join(', ')]) }} @endif</flux:text>

    <div class="mt-6 grid gap-6 lg:grid-cols-2">
        <x-ui.panel :heading="__('Health')" :padded="false">
            <x-slot:actions>
                <flux:link :href="route('system.health')" wire:navigate class="text-sm">{{ __('Details') }}</flux:link>
            </x-slot:actions>
            <ul class="divide-y divide-zinc-100 dark:divide-zinc-800">
                @foreach ($names as $key => $name)
                    @php($check = $checks->get($key))
                    <li class="flex items-center gap-3 px-5 py-2.5 text-sm">
                        <span class="w-40 shrink-0 font-medium text-zinc-800 dark:text-zinc-200">{{ $name }}</span>
                        <span class="min-w-0 flex-1 truncate text-zinc-500">{{ $check?->summary ?? __('Not checked yet.') }}</span>
                        <x-ui.badge :value="$check?->status ?? \App\Enums\HealthStatus::Unknown" />
                    </li>
                @endforeach
            </ul>
        </x-ui.panel>

        <x-ui.panel :heading="__('Recent sensitive actions')" :padded="false">
            <x-slot:actions>
                <flux:link :href="route('system.audit')" wire:navigate class="text-sm">{{ __('Audit log') }}</flux:link>
            </x-slot:actions>
            @if ($recentAudit->isEmpty())
                <x-ui.empty-state icon="shield-check" :heading="__('No audit entries')" />
            @else
                <ul class="divide-y divide-zinc-100 dark:divide-zinc-800">
                    @foreach ($recentAudit as $entry)
                        <li class="flex items-center gap-3 px-5 py-2.5 text-sm">
                            <code class="min-w-0 flex-1 truncate text-xs">{{ $entry->action }}</code>
                            <span class="shrink-0 text-xs text-zinc-500">{{ $entry->user?->name ?? __('System') }} · {{ $entry->created_at->diffForHumans() }}</span>
                        </li>
                    @endforeach
                </ul>
            @endif
        </x-ui.panel>
    </div>
</div>
