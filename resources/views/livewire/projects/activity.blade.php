<div class="flex flex-col gap-6">
    <flux:callout icon="information-circle" variant="secondary" :heading="__('Activity indicators')" :text="__('GitHub activity describes contributions to linked repositories. It is not a measure of competency or productivity and never validates tasks; mentors validate work in the Review Center.')" />

    <div class="grid grid-cols-2 gap-3 lg:grid-cols-4">
        @foreach ($types as $type)
            <x-ui.stat :label="$type->label()" :value="$totals[$type->value]" />
        @endforeach
    </div>

    <div class="grid gap-6 lg:grid-cols-2">
        <x-ui.panel :heading="__('Contributors')" :description="__('Attributed through verified GitHub accounts linked in Settings → GitHub.')" :padded="false">
            @if ($contributors->isEmpty())
                <x-ui.empty-state icon="users" :heading="__('No activity yet')" :description="__('Activity appears after the next synchronization of the linked repositories.')" />
            @else
                <x-ui.table :caption="__('Contributors')">
                    <x-slot:head>
                        <x-ui.table.th>{{ __('Contributor') }}</x-ui.table.th>
                        @foreach ($types as $type)
                            <x-ui.table.th align="end">{{ $type->label() }}</x-ui.table.th>
                        @endforeach
                    </x-slot:head>
                    @foreach ($contributors as $contributor)
                        <tr wire:key="contributor-{{ $loop->index }}">
                            <x-ui.table.td>
                                <div class="font-medium text-zinc-900 dark:text-white">{{ $contributor['user']?->name ?? ($contributor['login'] ? '@'.$contributor['login'] : __('Unknown author')) }}</div>
                                <div class="text-xs text-zinc-500">
                                    @if ($contributor['user'])
                                        {{ '@'.$contributor['login'] }}{{ $contributor['member'] ? '' : ' · '.__('not a project member') }}
                                    @else
                                        {{ __('Not linked to a platform account') }}
                                    @endif
                                </div>
                            </x-ui.table.td>
                            @foreach ($types as $type)
                                <x-ui.table.td align="end" class="tabular-nums">{{ $contributor['counts'][$type->value] }}</x-ui.table.td>
                            @endforeach
                        </tr>
                    @endforeach
                </x-ui.table>
            @endif
        </x-ui.panel>

        <x-ui.panel :heading="__('Recent activity')" :padded="false">
            @if ($recent->isEmpty())
                <x-ui.empty-state icon="code-bracket" :heading="__('No activity yet')" />
            @else
                <ul class="divide-y divide-zinc-100 dark:divide-zinc-800">
                    @foreach ($recent as $activity)
                        <li class="flex items-start gap-3 px-5 py-3 text-sm" wire:key="activity-{{ $activity->id }}">
                            <x-ui.badge :value="$activity->type" />
                            <div class="min-w-0 flex-1">
                                @if ($activity->url)
                                    <a href="{{ $activity->url }}" target="_blank" rel="noopener noreferrer" class="block truncate text-zinc-900 hover:underline dark:text-white">{{ $activity->number ? '#'.$activity->number.' ' : '' }}{{ $activity->title ?? $activity->external_id }}</a>
                                @else
                                    <span class="block truncate text-zinc-900 dark:text-white">{{ $activity->title ?? $activity->external_id }}</span>
                                @endif
                                <div class="text-xs text-zinc-500">{{ $activity->actor_login ? '@'.$activity->actor_login.' · ' : '' }}{{ $activity->repository->full_name }}{{ $activity->state ? ' · '.$activity->state : '' }}</div>
                            </div>
                            <span class="shrink-0 text-xs text-zinc-500">{{ $activity->occurred_at->diffForHumans() }}</span>
                        </li>
                    @endforeach
                </ul>
            @endif
        </x-ui.panel>
    </div>

    <x-ui.panel :heading="__('Synchronization')" :padded="false">
        <ul class="divide-y divide-zinc-100 dark:divide-zinc-800">
            @foreach ($repositories as $repo)
                <li class="flex flex-wrap items-center gap-x-3 gap-y-1 px-5 py-3 text-sm" wire:key="sync-{{ $repo->id }}">
                    <a href="{{ $repo->url() }}" target="_blank" rel="noopener noreferrer" class="min-w-0 flex-1 truncate font-medium text-zinc-900 hover:underline dark:text-white">{{ $repo->full_name }}</a>
                    @if ($repo->sync_status)
                        <x-ui.badge :value="$repo->sync_status" />
                    @endif
                    <span class="text-xs text-zinc-500">{{ $repo->last_synced_at ? __('Last synchronized :time', ['time' => $repo->last_synced_at->diffForHumans()]) : __('Never synchronized') }}</span>
                </li>
            @endforeach
        </ul>
    </x-ui.panel>
</div>
