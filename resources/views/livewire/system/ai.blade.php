<div>
    <x-ui.page-header :heading="__('Artificial Intelligence')" :description="__('FreeDev AI: module state, model settings, limits and monitoring.')" :breadcrumbs="[__('System') => route('system.dashboard'), __('Artificial Intelligence') => null]">
        <x-slot:actions>
            @if ($canRevert)
                <flux:modal.trigger name="confirm-ai-revert">
                    <flux:button size="sm" variant="ghost" icon="arrow-uturn-left">{{ __('Revert last change') }}</flux:button>
                </flux:modal.trigger>
            @endif
            <flux:button size="sm" icon="signal" wire:click="testConnection" wire:loading.attr="disabled" wire:target="testConnection">{{ __('Test AI connection') }}</flux:button>
        </x-slot:actions>
    </x-ui.page-header>

    <div class="grid gap-6 xl:grid-cols-3">
        <div class="space-y-6 xl:col-span-2">
            {{-- Module state --}}
            <x-ui.panel>
                <div class="flex flex-wrap items-center gap-4">
                    <div class="min-w-0 flex-1">
                        <div class="flex items-center gap-2">
                            <flux:heading level="2">{{ __('FreeDev AI module') }}</flux:heading>
                            <flux:badge size="sm" :color="$enabled ? 'green' : 'zinc'">{{ $enabled ? __('Enabled') : __('Disabled') }}</flux:badge>
                        </div>
                        <flux:text size="sm" class="mt-1">{{ __('Available to administrators, mentors and mentees when enabled. Disabling hides the assistant and keeps conversations.') }}</flux:text>
                    </div>
                    <flux:button size="sm" :variant="$enabled ? 'filled' : 'primary'" wire:click="toggle">{{ $enabled ? __('Disable') : __('Enable') }}</flux:button>
                </div>
            </x-ui.panel>

            <form wire:submit="save" class="space-y-6">
                <x-ui.panel :heading="__('Provider and models')">
                    <div class="space-y-5">
                        <div class="grid gap-5 sm:grid-cols-2">
                            <flux:select wire:model="provider" :label="__('Active provider')">
                                @foreach ($providers as $value => $label)
                                    <flux:select.option :value="$value">{{ $label }}</flux:select.option>
                                @endforeach
                            </flux:select>
                            <flux:input :value="$endpoint" :label="__('Endpoint')" readonly :description="__('Server-controlled (AI_BASE_URL); not editable here.')" />
                        </div>
                        <flux:error name="ai.provider" />

                        <flux:fieldset>
                            <flux:legend>{{ __('Available models') }}</flux:legend>
                            <flux:text size="sm" class="mb-3">{{ __('Models users can choose from. Installed models come from the last connection test.') }}</flux:text>
                            <flux:checkbox.group wire:model.live="models" class="grid gap-2 sm:grid-cols-2">
                                @foreach ($modelOptions as $option)
                                    <flux:checkbox :value="$option" wire:key="model-{{ $option }}"
                                        :label="$option" :description="in_array($option, $installed, true) ? __('Installed') : ($check ? __('Not found on the server') : null)" />
                                @endforeach
                            </flux:checkbox.group>
                            <div class="mt-3 flex max-w-md items-start gap-2">
                                <flux:input wire:model="newModel" wire:keydown.enter.prevent="addModel" size="sm" :placeholder="__('Add a model, e.g. qwen3:4b-instruct')" :aria-label="__('Model name')" />
                                <flux:button size="sm" wire:click="addModel">{{ __('Add') }}</flux:button>
                            </div>
                            <flux:error name="newModel" />
                            <flux:error name="ai.models" />
                            <flux:error name="ai.models.*" />
                        </flux:fieldset>

                        <flux:select wire:model="default_model" :label="__('Default model')" class="max-w-md">
                            @foreach ($models as $option)
                                <flux:select.option :value="$option">{{ $option }}</flux:select.option>
                            @endforeach
                        </flux:select>
                        <flux:error name="ai.default_model" />
                    </div>
                </x-ui.panel>

                <x-ui.panel :heading="__('Performance and limits')" :description="__('The local model runs on CPU: keep answers short and generations few.')">
                    <div class="grid gap-5 sm:grid-cols-2">
                        <div>
                            <flux:input type="number" wire:model="timeout" min="30" :max="$maxTimeout" :label="__('Request timeout (seconds)')" />
                            <flux:error name="ai.timeout" />
                        </div>
                        <div>
                            <flux:input type="number" wire:model="max_output" min="32" max="4096" :label="__('Maximum output tokens')" :description="__('About 1.5–2 tokens per second on the current server.')" />
                            <flux:error name="ai.max_output" />
                        </div>
                        <div>
                            <flux:input type="number" wire:model="context_length" min="512" max="32768" :label="__('Maximum context length (tokens)')" :description="__('System prompt, recent history and answer must fit in it.')" />
                            <flux:error name="ai.context_length" />
                        </div>
                        <div>
                            <flux:input type="number" wire:model="max_concurrent" min="1" max="8" :label="__('Maximum concurrent generations')" :description="__('Platform-wide. Requires as many AI worker processes.')" />
                            <flux:error name="ai.max_concurrent" />
                        </div>
                        <div>
                            <flux:input type="number" wire:model="daily_user_limit" min="0" max="1000" :label="__('Daily requests per user')" :description="__('0 means unlimited.')" />
                            <flux:error name="ai.daily_user_limit" />
                        </div>
                        <div>
                            <flux:input type="number" wire:model="retention_days" min="0" max="3650" :label="__('Conversation retention (days)')" :description="__('Inactive conversations are deleted after this delay. 0 keeps them.')" />
                            <flux:error name="ai.retention_days" />
                        </div>
                    </div>
                </x-ui.panel>

                <x-ui.panel :heading="__('System prompt')" :description="__('Defines the assistant’s pedagogical role. The answer language is added automatically from each user’s language.')">
                    <flux:textarea wire:model="system_prompt" rows="10" :placeholder="$defaultPrompt" :aria-label="__('System prompt')" />
                    <flux:error name="ai.system_prompt" />
                    <flux:text size="sm" class="mt-2">{{ __('Leave empty to use the built-in prompt shown as placeholder. Never include credentials or internal information: everything here is sent to the model.') }}</flux:text>
                </x-ui.panel>

                <div class="flex justify-end">
                    <flux:button variant="primary" type="submit">{{ __('Save settings') }}</flux:button>
                </div>
            </form>
        </div>

        {{-- Monitoring --}}
        <div class="space-y-6">
            <x-ui.panel :heading="__('Connection')">
                <dl class="space-y-3 text-sm">
                    <div class="flex items-center justify-between gap-3">
                        <dt class="text-zinc-500 dark:text-zinc-400">{{ __('Status') }}</dt>
                        <dd>
                            @if ($check)
                                <x-ui.badge :value="$check->status" />
                            @else
                                <flux:badge size="sm" color="zinc">{{ __('Not tested') }}</flux:badge>
                            @endif
                        </dd>
                    </div>
                    @if ($check)
                        <div>
                            <dd class="text-zinc-700 dark:text-zinc-300">{{ $check->summary }}</dd>
                            <dd class="mt-1 text-xs text-zinc-500">{{ __('Tested :time', ['time' => $check->checked_at->diffForHumans()]) }}@if ($check->meta['version'] ?? null) · {{ __('Version :version', ['version' => $check->meta['version']]) }}@endif</dd>
                        </div>
                    @endif
                    <div>
                        <dt class="text-zinc-500 dark:text-zinc-400">{{ __('Installed models') }}</dt>
                        <dd class="mt-1 flex flex-wrap gap-1">
                            @forelse ($installed as $name)
                                <flux:badge size="sm">{{ $name }}</flux:badge>
                            @empty
                                <span class="text-zinc-500">{{ __('Unknown — run a connection test.') }}</span>
                            @endforelse
                        </dd>
                    </div>
                    <div class="flex items-center justify-between gap-3">
                        <dt class="text-zinc-500 dark:text-zinc-400">{{ __('Queue') }}</dt>
                        <dd class="font-mono text-xs">{{ $queueConnection }} ({{ $queueDriver ?? __('missing') }})</dd>
                    </div>
                </dl>
                @if ($queueDriver === 'sync')
                    <flux:text size="sm" class="mt-3 text-amber-700 dark:text-amber-400">{{ __('The AI queue runs synchronously: answers block web requests. Use the dedicated AI worker in production.') }}</flux:text>
                @endif
            </x-ui.panel>

            <x-ui.panel :heading="__('Usage')">
                <x-slot:actions>
                    <flux:select wire:model.live="period" size="sm" class="w-36" :aria-label="__('Period')">
                        <flux:select.option value="1">{{ __('Last 24 hours') }}</flux:select.option>
                        <flux:select.option value="7">{{ __('Last 7 days') }}</flux:select.option>
                        <flux:select.option value="30">{{ __('Last 30 days') }}</flux:select.option>
                        <flux:select.option value="all">{{ __('All time') }}</flux:select.option>
                    </flux:select>
                </x-slot:actions>
                <dl class="grid grid-cols-2 gap-4 text-sm" wire:loading.class="opacity-60" wire:target="period">
                    <div><dt class="text-zinc-500 dark:text-zinc-400">{{ __('Total requests') }}</dt><dd class="mt-1 text-xl font-semibold tabular-nums">{{ number_format($stats['total']) }}</dd></div>
                    <div><dt class="text-zinc-500 dark:text-zinc-400">{{ __('Pending requests') }}</dt><dd class="mt-1 text-xl font-semibold tabular-nums">{{ $pending['queued'] + $pending['generating'] }}</dd><dd class="text-xs text-zinc-500">{{ __(':queued queued, :generating generating', $pending) }}</dd></div>
                    <div><dt class="text-zinc-500 dark:text-zinc-400">{{ __('Successful') }}</dt><dd class="mt-1 text-xl font-semibold tabular-nums text-emerald-700 dark:text-emerald-400">{{ number_format($stats['completed']) }}</dd></div>
                    <div><dt class="text-zinc-500 dark:text-zinc-400">{{ __('Failed') }}</dt><dd class="mt-1 text-xl font-semibold tabular-nums {{ $stats['failed'] ? 'text-red-600 dark:text-red-400' : '' }}">{{ number_format($stats['failed']) }}</dd><dd class="text-xs text-zinc-500">{{ __(':count stopped by users', ['count' => $stats['cancelled']]) }}</dd></div>
                    <div><dt class="text-zinc-500 dark:text-zinc-400">{{ __('Average generation time') }}</dt><dd class="mt-1 text-xl font-semibold tabular-nums">{{ $stats['average_ms'] !== null ? number_format($stats['average_ms'] / 1000, 1).' s' : '—' }}</dd></div>
                    <div><dt class="text-zinc-500 dark:text-zinc-400">{{ __('Tokens') }}</dt><dd class="mt-1 text-xl font-semibold tabular-nums">{{ number_format($stats['prompt_tokens'] + $stats['completion_tokens']) }}</dd><dd class="text-xs text-zinc-500">{{ __(':prompt input, :completion output', ['prompt' => number_format($stats['prompt_tokens']), 'completion' => number_format($stats['completion_tokens'])]) }}</dd></div>
                </dl>
            </x-ui.panel>
        </div>
    </div>

    <x-ui.confirm-dialog name="confirm-ai-revert" :heading="__('Revert the last change?')" :description="__('Each setting returns to the value it had before the last save.')">
        <flux:button variant="primary" wire:click="revert" x-on:click="$flux.modals().close()">{{ __('Revert') }}</flux:button>
    </x-ui.confirm-dialog>
</div>
