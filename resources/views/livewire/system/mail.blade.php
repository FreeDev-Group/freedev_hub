<div>
    <x-ui.page-header :heading="__('Mail and SMTP')" :description="__('Outgoing mail server, sender identity, templates and delivery history.')" :breadcrumbs="[__('System') => route('system.dashboard'), __('Mail and SMTP') => null]">
        <x-slot:actions>
            <flux:badge size="sm" :color="$enabled ? 'green' : 'zinc'">{{ __('Active mailer: :mailer', ['mailer' => $activeMailer]) }}</flux:badge>
            @if ($canRevert)
                <flux:modal.trigger name="confirm-mail-revert">
                    <flux:button size="sm" variant="ghost" icon="arrow-uturn-left">{{ __('Revert last change') }}</flux:button>
                </flux:modal.trigger>
            @endif
        </x-slot:actions>
    </x-ui.page-header>

    <div class="grid gap-6 lg:grid-cols-3">
        <form wire:submit="save" class="space-y-6 lg:col-span-2">
            <x-ui.panel :heading="__('SMTP server')" :description="__('Saved settings override the server .env mail configuration. The connection is tested before saving.')">
                <div class="space-y-5">
                    <flux:checkbox wire:model.live="enabled" :label="__('Send mail through this SMTP server')" />
                    <div class="grid gap-5 sm:grid-cols-3">
                        <flux:input wire:model="host" :label="__('Host')" placeholder="smtp.example.com" class="sm:col-span-2" />
                        <flux:input wire:model="port" type="number" :label="__('Port')" />
                    </div>
                    <flux:error name="mail.host" />
                    <flux:error name="mail.port" />
                    <flux:radio.group wire:model="encryption" :label="__('Encryption')" variant="segmented" size="sm" class="w-fit">
                        <flux:radio value="tls" label="STARTTLS" />
                        <flux:radio value="ssl" label="SSL/TLS" />
                        <flux:radio value="none" :label="__('None')" />
                    </flux:radio.group>
                    <div class="grid gap-5 sm:grid-cols-2">
                        <flux:input wire:model="username" :label="__('Username')" autocomplete="off" />
                        <div>
                            <flux:input wire:model="password" type="password" :label="__('Password')" autocomplete="new-password" :placeholder="$passwordSet ? '••••••••' : ''" :description="$passwordSet ? __('Stored encrypted. Leave empty to keep it.') : null" />
                            <flux:error name="mail.password" />
                        </div>
                    </div>
                </div>
            </x-ui.panel>

            <x-ui.panel :heading="__('Sender')">
                <div class="grid gap-5 sm:grid-cols-2">
                    <div>
                        <flux:input wire:model="from_address" type="email" :label="__('Sender address')" />
                        <flux:error name="mail.from_address" />
                    </div>
                    <flux:input wire:model="from_name" :label="__('Sender name')" :placeholder="config('app.name')" />
                </div>
            </x-ui.panel>

            @if ($testResult)
                <flux:callout :variant="$testOk ? 'success' : 'danger'" :icon="$testOk ? 'check-circle' : 'exclamation-triangle'" :heading="$testResult" />
            @endif

            <div class="flex flex-wrap justify-end gap-2">
                <flux:button type="button" icon="signal" wire:click="testConnection" wire:loading.attr="disabled" wire:target="testConnection">{{ __('Test connection') }}</flux:button>
                <flux:button variant="primary" type="submit" wire:loading.attr="disabled" wire:target="save">{{ __('Test and save') }}</flux:button>
            </div>
        </form>

        <div class="space-y-6">
            <x-ui.panel :heading="__('Send a test email')">
                <form wire:submit="sendTest" class="space-y-3">
                    <flux:input wire:model="recipient" type="email" :label="__('Recipient')" />
                    <flux:error name="recipient" />
                    <flux:button type="submit" icon="paper-airplane" class="w-full">{{ __('Send test email') }}</flux:button>
                </form>
            </x-ui.panel>

            <x-ui.panel :heading="__('Email templates')" :padded="false">
                <ul class="divide-y divide-zinc-100 dark:divide-zinc-800">
                    @foreach ($definitions as $key => $definition)
                        <li class="flex items-center gap-3 px-5 py-3">
                            <div class="min-w-0 flex-1">
                                <div class="truncate text-sm font-medium text-zinc-900 dark:text-white">{{ $definition['label'] }}</div>
                                <div class="text-xs text-zinc-500">{{ isset($customized[$key]) ? __('Customized') : __('Default') }}</div>
                            </div>
                            <flux:button size="sm" variant="ghost" wire:click="editTemplate('{{ $key }}')">{{ __('Edit') }}</flux:button>
                        </li>
                    @endforeach
                </ul>
            </x-ui.panel>
        </div>
    </div>

    <x-ui.panel class="mt-6" :heading="__('Delivery history')" :description="__('Messages handed to the mail server, and failed test emails.')" :padded="false">
        @if ($deliveries->isEmpty())
            <x-ui.empty-state icon="envelope" :heading="__('No emails sent yet')" />
        @else
            <x-ui.table :caption="__('Delivery history')">
                <x-slot:head>
                    <x-ui.table.th>{{ __('Recipient') }}</x-ui.table.th>
                    <x-ui.table.th>{{ __('Subject') }}</x-ui.table.th>
                    <x-ui.table.th>{{ __('Status') }}</x-ui.table.th>
                    <x-ui.table.th align="end">{{ __('Date') }}</x-ui.table.th>
                </x-slot:head>
                @foreach ($deliveries as $delivery)
                    <tr wire:key="delivery-{{ $delivery->id }}">
                        <x-ui.table.td>{{ $delivery->recipient }}</x-ui.table.td>
                        <x-ui.table.td class="max-w-xs truncate">{{ $delivery->subject }}</x-ui.table.td>
                        <x-ui.table.td>
                            <flux:badge size="sm" :color="$delivery->status === 'sent' ? 'green' : 'red'">{{ $delivery->status === 'sent' ? __('Sent') : __('Failed') }}</flux:badge>
                            @if ($delivery->error)
                                <div class="mt-1 max-w-sm truncate text-xs text-red-600 dark:text-red-400" title="{{ $delivery->error }}">{{ $delivery->error }}</div>
                            @endif
                        </x-ui.table.td>
                        <x-ui.table.td align="end" class="text-zinc-500">{{ $delivery->created_at->isoFormat('lll') }}</x-ui.table.td>
                    </tr>
                @endforeach
            </x-ui.table>
            <x-ui.pagination :paginator="$deliveries" />
        @endif
    </x-ui.panel>

    <flux:modal name="template-form" class="w-full max-w-xl">
        <form wire:submit="saveTemplate" class="space-y-5">
            <flux:heading size="lg">{{ $definitions[$templateKey]['label'] ?? __('Template') }}</flux:heading>
            <flux:input wire:model="templateSubject" :label="__('Subject')" />
            <flux:textarea wire:model="templateBody" :label="__('Body')" rows="8" :description="__('Blank lines separate paragraphs. A paragraph containing only :url becomes the button.', ['url' => ':url'])" />
            @if ($templateKey)
                <flux:text size="sm">{{ __('Placeholders') }}: <code>{{ implode(' ', $definitions[$templateKey]['placeholders']) }}</code></flux:text>
            @endif
            <flux:error name="template" />
            <div class="flex justify-end gap-2">
                <flux:modal.close><flux:button variant="ghost">{{ __('Cancel') }}</flux:button></flux:modal.close>
                <flux:button variant="primary" type="submit">{{ __('Save') }}</flux:button>
            </div>
        </form>
    </flux:modal>

    <x-ui.confirm-dialog name="confirm-mail-revert" :heading="__('Revert the last mail change?')" :description="__('The previous SMTP settings become active immediately, without a connection test.')">
        <flux:button variant="primary" wire:click="revert" x-on:click="$flux.modals().close()">{{ __('Revert') }}</flux:button>
    </x-ui.confirm-dialog>
</div>
