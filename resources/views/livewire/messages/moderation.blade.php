<div>
    <x-ui.page-header :heading="__('Communication moderation')"
        :description="__('Reported messages and organizational channels. Private conversations are never listed: only messages that a participant reported are shown.')" />

    <flux:radio.group wire:model.live="tab" variant="segmented" size="sm" class="mb-6 w-fit" :aria-label="__('Sections')">
        <flux:radio value="reports" :label="$openCount ? __('Reports (:count open)', ['count' => $openCount]) : __('Reports')" />
        <flux:radio value="channels" :label="__('Channels')" />
    </flux:radio.group>

    <x-ui.panel :padded="false">
        @if ($tab === 'reports')
            <x-ui.toolbar>
                <flux:select wire:model.live="status" class="sm:max-w-52" :aria-label="__('Status')">
                    <flux:select.option value="">{{ __('All statuses') }}</flux:select.option>
                    @foreach ($statuses as $option)<flux:select.option :value="$option->value">{{ $option->label() }}</flux:select.option>@endforeach
                </flux:select>
            </x-ui.toolbar>

            @if ($reports->isEmpty())
                <x-ui.empty-state icon="flag" :heading="__('No reports')" :description="__('Messages reported by participants appear here.')" />
            @else
                <ul class="divide-y divide-zinc-100 dark:divide-zinc-800">
                    @foreach ($reports as $report)
                        @php($conv = $report->message?->conversation)
                        <li class="px-5 py-4" wire:key="report-{{ $report->id }}">
                            <div class="flex flex-wrap items-center gap-2 text-xs text-zinc-500 dark:text-zinc-400">
                                <x-ui.badge :value="$report->status" />
                                <span class="font-medium text-zinc-900 dark:text-white">{{ $report->reason->label() }}</span>
                                <span>{{ __('Reported by :name', ['name' => $report->reporter?->name]) }}</span>
                                <time datetime="{{ $report->created_at->toIso8601String() }}">{{ $report->created_at->isoFormat('lll') }}</time>
                                <span>·</span>
                                <span>
                                    @if ($conv?->type?->isChannel())
                                        {{ $conv->name }} · {{ $conv->project?->name ?? $conv->cohort?->name }}
                                    @else
                                        {{ __('Private conversation') }}
                                    @endif
                                </span>
                            </div>
                            <div class="mt-2 rounded-md border border-zinc-200 bg-zinc-50 p-3 dark:border-zinc-700 dark:bg-zinc-800/50">
                                <div class="mb-1 text-xs text-zinc-500">{{ __('Message by :name', ['name' => $report->message?->author?->name ?? __('Former user')]) }}</div>
                                @if ($report->message?->deleted_at)
                                    <p class="text-sm italic text-zinc-400">{{ __('This message was deleted.') }}</p>
                                @else
                                    <div class="ai-markdown msg-body text-sm">{!! $report->message?->html !!}</div>
                                @endif
                            </div>
                            @if ($report->details)
                                <p class="mt-2 text-sm text-zinc-600 dark:text-zinc-300"><span class="font-medium">{{ __('Details') }}:</span> {{ $report->details }}</p>
                            @endif
                            @if ($report->status === \App\Enums\ReportStatus::Open)
                                @can('resolve', $report)
                                    <div class="mt-3 flex gap-2">
                                        <flux:button size="sm" variant="ghost" icon="check" wire:click="startResolve({{ $report->id }}, false)">{{ __('Dismiss') }}</flux:button>
                                        @unless ($report->message?->deleted_at)
                                            <flux:button size="sm" variant="danger" icon="trash" wire:click="startResolve({{ $report->id }}, true)">{{ __('Remove message') }}</flux:button>
                                        @endunless
                                    </div>
                                @else
                                    <flux:text size="sm" class="mt-3">{{ __('Another moderator must handle this report.') }}</flux:text>
                                @endcan
                            @else
                                <flux:text size="sm" class="mt-3">{{ __('Handled by :name on :date.', ['name' => $report->reviewer?->name ?? '—', 'date' => $report->reviewed_at?->isoFormat('lll')]) }} {{ $report->resolution }}</flux:text>
                            @endif
                        </li>
                    @endforeach
                </ul>
                <x-ui.pagination :paginator="$reports" />
            @endif
        @else
            <x-ui.toolbar>
                <flux:input wire:model.live.debounce.300ms="search" icon="magnifying-glass" :placeholder="__('Channel, project or cohort')" class="sm:max-w-xs" :aria-label="__('Search')" clearable />
                <flux:checkbox wire:model.live="inactive" :label="__('Inactive for 30 days')" />
            </x-ui.toolbar>

            @if ($channels->isEmpty())
                <x-ui.empty-state icon="hashtag" :heading="__('No channels')" :description="__('Project and cohort channels are created when members open Messages.')" />
            @else
                <x-ui.table :caption="__('Channels')">
                    <x-slot:head>
                        <x-ui.table.th>{{ __('Channel') }}</x-ui.table.th>
                        <x-ui.table.th>{{ __('In') }}</x-ui.table.th>
                        <x-ui.table.th align="end">{{ __('Messages') }}</x-ui.table.th>
                        <x-ui.table.th>{{ __('Last activity') }}</x-ui.table.th>
                        <x-ui.table.th align="end"><span class="sr-only">{{ __('Actions') }}</span></x-ui.table.th>
                    </x-slot:head>
                    @foreach ($channels as $channel)
                        <tr wire:key="channel-{{ $channel->id }}">
                            <x-ui.table.td>
                                <span class="font-medium text-zinc-900 dark:text-white">{{ $channel->name }}</span>
                                @if ($channel->archived_at)<flux:badge size="sm" color="zinc" class="ms-2">{{ __('Archived') }}</flux:badge>@endif
                            </x-ui.table.td>
                            <x-ui.table.td>{{ $channel->type->label() }} · {{ $channel->project?->name ?? $channel->cohort?->name }}</x-ui.table.td>
                            <x-ui.table.td align="end">{{ $channel->messages_count }}</x-ui.table.td>
                            <x-ui.table.td>{{ $channel->last_message_at?->diffForHumans() ?? __('Never') }}</x-ui.table.td>
                            <x-ui.table.td align="end">
                                <div class="flex justify-end gap-1">
                                    <flux:button size="xs" variant="ghost" :href="route('messages.index', $channel)" wire:navigate>{{ __('Open') }}</flux:button>
                                    <flux:button size="xs" variant="ghost" wire:click="toggleArchive({{ $channel->id }})">{{ $channel->archived_at ? __('Reopen') : __('Archive') }}</flux:button>
                                </div>
                            </x-ui.table.td>
                        </tr>
                    @endforeach
                </x-ui.table>
                <x-ui.pagination :paginator="$channels" />
            @endif
        @endif
    </x-ui.panel>

    <flux:modal name="report-resolve" class="w-full max-w-md">
        <form wire:submit="resolve" class="space-y-5">
            <div>
                <flux:heading size="lg">{{ $remove ? __('Remove the reported message?') : __('Dismiss this report?') }}</flux:heading>
                <flux:text class="mt-1">{{ $remove ? __('The message text and files are removed for everyone. The decision is recorded in the audit log.') : __('The message stays visible. The decision is recorded in the audit log.') }}</flux:text>
            </div>
            <flux:textarea wire:model="resolution" :label="__('Note (optional)')" rows="3" maxlength="1000" />
            <div class="flex justify-end gap-2">
                <flux:modal.close><flux:button variant="ghost">{{ __('Cancel') }}</flux:button></flux:modal.close>
                <flux:button type="submit" :variant="$remove ? 'danger' : 'primary'">{{ $remove ? __('Remove message') : __('Dismiss') }}</flux:button>
            </div>
        </form>
    </flux:modal>
</div>
