<div>
    @if ($openOnLoad)
        <div wire:init="create"></div>
    @endif

    <x-ui.page-header :heading="__('Projects')" :description="__('Practical projects where mentees apply what they learn.')">
        @if ($canCreate)
            <x-slot:actions>
                <flux:button variant="primary" icon="plus" wire:click="create">{{ __('New project') }}</flux:button>
            </x-slot:actions>
        @endif
    </x-ui.page-header>

    <div class="mb-4 flex flex-col gap-3 sm:flex-row sm:items-center">
        <flux:input wire:model.live.debounce.300ms="search" icon="magnifying-glass" :placeholder="__('Search projects')" class="sm:max-w-xs" :aria-label="__('Search')" clearable />
        <flux:select wire:model.live="status" class="sm:max-w-44" :aria-label="__('Status')">
            <flux:select.option value="">{{ __('Any status') }}</flux:select.option>
            @foreach ($statuses as $option)
                <flux:select.option :value="$option->value">{{ $option->label() }}</flux:select.option>
            @endforeach
        </flux:select>
    </div>

    @if ($projects->isEmpty())
        <x-ui.panel :padded="false">
            @if ($search !== '' || $status !== '')
                <x-ui.empty-state icon="magnifying-glass" :heading="__('No matching projects')" :description="__('Try a different search or status.')" />
            @else
                <x-ui.empty-state icon="folder" :heading="__('No projects yet')" :description="$canCreate ? __('Create a project, add mentees and break the work into tasks.') : __('Projects you take part in will appear here.')">
                    @if ($canCreate)
                        <flux:button size="sm" icon="plus" wire:click="create">{{ __('New project') }}</flux:button>
                    @endif
                </x-ui.empty-state>
            @endif
        </x-ui.panel>
    @else
        <div class="grid gap-4 md:grid-cols-2 xl:grid-cols-3">
            @foreach ($projects as $project)
                @php($progress = $project->tasks_count ? (int) round($project->validated_tasks_count / $project->tasks_count * 100) : 0)
                <a href="{{ route('projects.show', $project) }}" wire:navigate wire:key="project-{{ $project->id }}"
                   class="group flex flex-col rounded-xl border border-zinc-200 bg-white p-5 transition-colors hover:border-zinc-300 focus-visible:outline-2 dark:border-zinc-800 dark:bg-zinc-900 dark:hover:border-zinc-700">
                    <div class="flex items-start justify-between gap-3">
                        <h2 class="font-medium text-zinc-900 group-hover:underline dark:text-white">{{ $project->name }}</h2>
                        <x-ui.badge :value="$project->status" />
                    </div>
                    @if ($project->description)
                        <p class="mt-1 line-clamp-2 text-sm text-zinc-500 dark:text-zinc-400">{{ $project->description }}</p>
                    @endif

                    <div class="mt-auto pt-5">
                        <div class="mb-1.5 flex justify-between text-xs text-zinc-500 dark:text-zinc-400">
                            <span>{{ __(':done of :total tasks validated', ['done' => $project->validated_tasks_count, 'total' => $project->tasks_count]) }}</span>
                            <span class="tabular-nums">{{ $progress }}%</span>
                        </div>
                        <flux:progress :value="$progress" :aria-label="__('Progress')" />

                        <div class="mt-4 flex items-center justify-between gap-2">
                            <div class="flex gap-0.5">
                                @foreach ($project->members->take(5) as $member)
                                    <flux:avatar size="xs" circle :name="$member->name" :initials="$member->initials()" :tooltip="$member->name" />
                                @endforeach
                                @if ($project->members->count() > 5)
                                    <flux:avatar size="xs" circle>+{{ $project->members->count() - 5 }}</flux:avatar>
                                @endif
                            </div>
                            <div class="flex items-center gap-2 text-xs text-zinc-500 dark:text-zinc-400">
                                @if ($project->blocked_tasks_count)
                                    <flux:badge size="sm" color="red" icon="exclamation-triangle">{{ $project->blocked_tasks_count }}</flux:badge>
                                @endif
                                @if ($project->due_on)
                                    <span>{{ __('Due :date', ['date' => $project->due_on->isoFormat('ll')]) }}</span>
                                @endif
                            </div>
                        </div>
                    </div>
                </a>
            @endforeach
        </div>
        <div class="mt-6">{{ $projects->links() }}</div>
    @endif

    @if ($canCreate)
        <flux:modal name="project-create" class="w-full max-w-lg">
            <form wire:submit="save" class="space-y-5">
                <flux:heading size="lg">{{ __('New project') }}</flux:heading>
                <flux:input wire:model="name" :label="__('Name')" required />
                <flux:textarea wire:model="description" :label="__('Description')" rows="3" />
                <div class="grid gap-5 sm:grid-cols-2">
                    <flux:input wire:model="starts_on" :label="__('Start date')" type="date" />
                    <flux:input wire:model="due_on" :label="__('Due date')" type="date" />
                </div>
                <flux:text size="sm">{{ __('You will be the lead mentor of this project.') }}</flux:text>
                <div class="flex justify-end gap-2">
                    <flux:modal.close><flux:button variant="ghost">{{ __('Cancel') }}</flux:button></flux:modal.close>
                    <flux:button variant="primary" type="submit">{{ __('Create project') }}</flux:button>
                </div>
            </form>
        </flux:modal>
    @endif
</div>
