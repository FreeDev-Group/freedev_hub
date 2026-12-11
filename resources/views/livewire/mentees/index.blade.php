<div>
    @if ($openOnLoad)
        <div wire:init="openCreate"></div>
    @endif

    <x-ui.page-header :heading="__('Mentees')" :description="__('Mentees you currently mentor.')">
        @if ($canCreate)
            <x-slot:actions>
                <flux:button variant="primary" icon="user-plus" wire:click="openCreate">{{ __('Add mentee') }}</flux:button>
            </x-slot:actions>
        @endif
    </x-ui.page-header>

    <x-ui.panel :padded="false">
        <x-ui.toolbar>
            <flux:input wire:model.live.debounce.300ms="search" icon="magnifying-glass" :placeholder="__('Search mentees')" class="sm:max-w-xs" :aria-label="__('Search')" clearable />
            @if ($cohorts->count() > 1)
                <flux:select wire:model.live="cohort" class="sm:max-w-44" :aria-label="__('Cohort')">
                    <flux:select.option value="">{{ __('All cohorts') }}</flux:select.option>
                    @foreach ($cohorts as $option)
                        <flux:select.option :value="$option->id">{{ $option->name }}</flux:select.option>
                    @endforeach
                </flux:select>
            @endif
            @if ($filtered)
                <flux:button variant="ghost" size="sm" wire:click="clearFilters">{{ __('Clear filters') }}</flux:button>
            @endif
        </x-ui.toolbar>

        @if ($mentees->isEmpty())
            @if ($filtered)
                <x-ui.empty-state icon="magnifying-glass" :heading="__('No matching mentees')" :description="__('Try a different search or clear the filters.')" />
            @else
                <x-ui.empty-state icon="user-group" :heading="__('No mentees assigned')" :description="$canCreate ? __('Add a mentee to invite them, or wait for an administrator to assign one to you.') : __('Mentees assigned to you by an administrator will appear here.')" />
            @endif
        @else
            <x-ui.table :caption="__('Mentees')">
                <x-slot:head>
                    <x-ui.table.th sortable="name" :sort-by="$sortBy" :sort-direction="$sortDirection">{{ __('Mentee') }}</x-ui.table.th>
                    <x-ui.table.th>{{ __('Cohort') }}</x-ui.table.th>
                    <x-ui.table.th>{{ __('Account') }}</x-ui.table.th>
                    <x-ui.table.th class="hidden md:table-cell">{{ __('Mentored since') }}</x-ui.table.th>
                    <x-ui.table.th align="end" sortable="goals" :sort-by="$sortBy" :sort-direction="$sortDirection">{{ __('Open goals') }}</x-ui.table.th>
                    <x-ui.table.th sortable="report" :sort-by="$sortBy" :sort-direction="$sortDirection">{{ __('Last weekly report') }}</x-ui.table.th>
                </x-slot:head>

                @foreach ($mentees as $mentee)
                    <tr wire:key="mentee-{{ $mentee->id }}">
                        <x-ui.table.td>
                            <a href="{{ route('mentees.show', $mentee) }}" wire:navigate class="group flex items-center gap-3">
                                <flux:avatar size="xs" :name="$mentee->name" :initials="$mentee->initials()" />
                                <span class="font-medium text-zinc-900 group-hover:underline dark:text-white">{{ $mentee->name }}</span>
                            </a>
                        </x-ui.table.td>
                        <x-ui.table.td>{{ $mentee->cohort?->name ?? '—' }}</x-ui.table.td>
                        <x-ui.table.td>
                            @php($accountStatus = $mentee->accountStatus())
                            <div class="flex items-center gap-1">
                                <x-ui.badge :value="$accountStatus" />
                                @if ($canCreate && $mentee->is_active && $mentee->isPendingActivation())
                                    <flux:tooltip :content="$mentee->invitation_sent_at || $mentee->invitation_failed_at ? __('Resend invitation') : __('Send invitation')">
                                        <flux:button variant="ghost" size="xs" icon="envelope" wire:click="resendInvitation({{ $mentee->id }})" />
                                    </flux:tooltip>
                                @endif
                            </div>
                            @if ($accountStatus === \App\Enums\AccountStatus::DeliveryFailed)
                                <div class="mt-1 text-xs text-red-600 dark:text-red-400">{{ __('Check the address and resend.') }}</div>
                            @elseif ($accountStatus === \App\Enums\AccountStatus::Pending && $mentee->invitation_sent_at)
                                <div class="mt-1 text-xs text-zinc-500">{{ __('Invited :time', ['time' => $mentee->invitation_sent_at->diffForHumans()]) }}</div>
                            @elseif ($accountStatus === \App\Enums\AccountStatus::Pending)
                                <div class="mt-1 text-xs text-zinc-500">{{ __('Invitation not sent yet') }}</div>
                            @endif
                        </x-ui.table.td>
                        <x-ui.table.td class="hidden text-zinc-500 md:table-cell">{{ $mentee->activeMentorship->started_at->isoFormat('ll') }}</x-ui.table.td>
                        <x-ui.table.td align="end" class="tabular-nums">{{ $mentee->open_goals_count }}</x-ui.table.td>
                        <x-ui.table.td>
                            @if ($mentee->last_report_week)
                                <span class="text-zinc-500">{{ __('Week of :date', ['date' => \Illuminate\Support\Carbon::parse($mentee->last_report_week)->isoFormat('ll')]) }}</span>
                                @if ($mentee->pending_reports_count)
                                    <flux:badge size="sm" color="amber" class="ms-2">{{ trans_choice(':count to review|:count to review', $mentee->pending_reports_count) }}</flux:badge>
                                @endif
                            @else
                                <span class="text-zinc-400">{{ __('None yet') }}</span>
                            @endif
                        </x-ui.table.td>
                    </tr>
                @endforeach
            </x-ui.table>

            <x-ui.pagination :paginator="$mentees" />
        @endif
    </x-ui.panel>

    @if ($canCreate)
        <flux:modal name="create-mentee" class="w-full max-w-lg">
            <form wire:submit="createMentee" class="space-y-5">
                <div>
                    <flux:heading size="lg">{{ __('Add mentee') }}</flux:heading>
                    <flux:text class="mt-1">{{ __('Creates a mentee account assigned to you and emails an invitation.') }}</flux:text>
                </div>

                <flux:input wire:model="name" :label="__('Full name')" required autocomplete="off" />
                <flux:input wire:model="email" :label="__('Email address')" type="email" required autocomplete="off" />

                <div @class(['grid gap-5', 'sm:grid-cols-2' => $assignableCohorts->isNotEmpty()])>
                    <flux:select wire:model="locale" :label="__('Preferred language')">
                        @foreach ($locales as $option)
                            <flux:select.option :value="$option->value">{{ $option->label() }}</flux:select.option>
                        @endforeach
                    </flux:select>

                    @if ($assignableCohorts->isNotEmpty())
                        <flux:select wire:model="cohort_id" :label="__('Cohort')">
                            <flux:select.option value="">{{ __('No cohort') }}</flux:select.option>
                            @foreach ($assignableCohorts as $option)
                                <flux:select.option :value="$option->id">{{ $option->name }}</flux:select.option>
                            @endforeach
                        </flux:select>
                    @endif
                </div>

                <flux:callout icon="envelope" variant="secondary" :text="trans_choice('The mentee receives an invitation email to choose their password. The link is valid for :count hour and works once.|The mentee receives an invitation email to choose their password. The link is valid for :count hours and works once.', $invitationHours)" />

                <div class="flex justify-end gap-2">
                    <flux:modal.close><flux:button variant="ghost">{{ __('Cancel') }}</flux:button></flux:modal.close>
                    <flux:button variant="primary" type="submit">{{ __('Create and invite') }}</flux:button>
                </div>
            </form>
        </flux:modal>
    @endif
</div>
