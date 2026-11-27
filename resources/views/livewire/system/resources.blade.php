<div>
    @if ($openOnLoad)
        <div wire:init="create"></div>
    @endif

    <x-ui.page-header :heading="__('Resource Center')" :description="__('Shared library: tools, documentation, starter kits and opportunities, with role and cohort visibility.')" :breadcrumbs="[__('System') => route('system.dashboard'), __('Resource Center') => null]">
        <x-slot:actions>
            <flux:button icon="folder-plus" wire:click="editCategory">{{ __('New category') }}</flux:button>
            <flux:button variant="primary" icon="plus" wire:click="create" :disabled="$categories->isEmpty()">{{ __('New resource') }}</flux:button>
        </x-slot:actions>
    </x-ui.page-header>

    @error('category')
        <flux:callout variant="danger" icon="exclamation-triangle" class="mb-4" :heading="$message" />
    @enderror

    <div class="grid gap-6 lg:grid-cols-4">
        <x-ui.panel :heading="__('Categories')" :padded="false" class="lg:order-2">
            <ul class="divide-y divide-zinc-100 dark:divide-zinc-800">
                @forelse ($categories as $cat)
                    <li class="flex items-center gap-2 px-4 py-2.5 text-sm" wire:key="cat-{{ $cat->id }}">
                        <flux:icon :icon="$cat->icon" variant="micro" class="text-zinc-400" />
                        <span class="min-w-0 flex-1 truncate">{{ $cat->name }}</span>
                        <span class="text-xs tabular-nums text-zinc-500">{{ $cat->resources_count }}</span>
                        <flux:dropdown position="bottom" align="end">
                            <flux:button variant="ghost" size="xs" icon="ellipsis-horizontal" :aria-label="__('Actions for :name', ['name' => $cat->name])" />
                            <flux:menu>
                                <flux:menu.item icon="pencil-square" wire:click="editCategory({{ $cat->id }})">{{ __('Edit') }}</flux:menu.item>
                                @if ($cat->resources_count === 0)
                                    <flux:menu.item icon="trash" variant="danger" wire:click="deleteCategory({{ $cat->id }})" wire:confirm="{{ __('Delete this category?') }}">{{ __('Delete') }}</flux:menu.item>
                                @endif
                            </flux:menu>
                        </flux:dropdown>
                    </li>
                @empty
                    <li><x-ui.empty-state icon="folder" :heading="__('No categories')" /></li>
                @endforelse
            </ul>
        </x-ui.panel>

        <x-ui.panel :padded="false" class="lg:col-span-3">
            <x-ui.toolbar>
                <flux:input wire:model.live.debounce.300ms="search" icon="magnifying-glass" :placeholder="__('Search resources')" class="sm:max-w-xs" :aria-label="__('Search')" clearable />
                <flux:select wire:model.live="status" class="sm:max-w-40" :aria-label="__('Status')">
                    <flux:select.option value="">{{ __('Any status') }}</flux:select.option>
                    @foreach ($statuses as $option)
                        <flux:select.option :value="$option->value">{{ $option->label() }}</flux:select.option>
                    @endforeach
                </flux:select>
                <flux:select wire:model.live="category" class="sm:max-w-52" :aria-label="__('Category')">
                    <flux:select.option value="">{{ __('All categories') }}</flux:select.option>
                    @foreach ($categories as $option)
                        <flux:select.option :value="$option->id">{{ $option->name }}</flux:select.option>
                    @endforeach
                </flux:select>
            </x-ui.toolbar>

            @if ($resources->isEmpty())
                <x-ui.empty-state icon="book-open" :heading="$filtered ? __('No matching resources') : __('No resources yet')" :description="$filtered ? __('Try a different search or filter.') : __('Add tools, documentation and opportunities for the community.')" />
            @else
                <x-ui.table :caption="__('Resources')" wire:loading.class="opacity-60">
                    <x-slot:head>
                        <x-ui.table.th>{{ __('Resource') }}</x-ui.table.th>
                        <x-ui.table.th>{{ __('Status') }}</x-ui.table.th>
                        <x-ui.table.th>{{ __('Visible to') }}</x-ui.table.th>
                        <x-ui.table.th align="end"><span class="sr-only">{{ __('Actions') }}</span></x-ui.table.th>
                    </x-slot:head>
                    @foreach ($resources as $resource)
                        <tr wire:key="resource-{{ $resource->id }}">
                            <x-ui.table.td class="whitespace-normal">
                                <div class="font-medium text-zinc-900 dark:text-white">{{ $resource->title }}</div>
                                <div class="text-xs text-zinc-500">{{ $resource->category->name }} · {{ $resource->hasFile() ? __('File') : __('Link') }}</div>
                            </x-ui.table.td>
                            <x-ui.table.td><x-ui.badge :value="$resource->status" /></x-ui.table.td>
                            <x-ui.table.td class="whitespace-normal text-xs text-zinc-500">
                                @php($roleRules = collect($resource->visibilityValues('role'))->map(fn ($r) => \App\Enums\Role::tryFrom($r)?->label()))
                                @php($cohortRules = $cohorts->whereIn('id', $resource->visibilityValues('cohort'))->pluck('name'))
                                {{ $roleRules->isEmpty() && $cohortRules->isEmpty() ? __('Everyone') : $roleRules->merge($cohortRules)->join(', ') }}
                            </x-ui.table.td>
                            <x-ui.table.td align="end">
                                <flux:button size="sm" variant="ghost" icon="pencil-square" wire:click="edit({{ $resource->id }})" :aria-label="__('Edit')" />
                            </x-ui.table.td>
                        </tr>
                    @endforeach
                </x-ui.table>
                <x-ui.pagination :paginator="$resources" />
            @endif
        </x-ui.panel>
    </div>

    <flux:modal name="resource-form" class="w-full max-w-2xl">
        <form wire:submit="save" class="space-y-5">
            <flux:heading size="lg">{{ $editingId ? __('Edit resource') : __('New resource') }}</flux:heading>
            <div class="grid gap-5 sm:grid-cols-2">
                <flux:input wire:model="form.title" :label="__('Title')" required />
                <flux:select wire:model="form.resource_category_id" :label="__('Category')">
                    @foreach ($categories as $option)
                        <flux:select.option :value="$option->id">{{ $option->name }}</flux:select.option>
                    @endforeach
                </flux:select>
            </div>
            <flux:error name="title" /><flux:error name="resource_category_id" />
            <flux:textarea wire:model="form.description" :label="__('Description')" rows="2" />
            <div class="grid gap-5 sm:grid-cols-3">
                <div class="sm:col-span-2">
                    <flux:input wire:model="form.url" type="url" :label="__('External URL')" placeholder="https://" />
                    <flux:error name="url" />
                </div>
                <div>
                    <flux:input wire:model="form.icon" :label="__('Icon')" placeholder="link" :description="__('Heroicon name')" />
                    <flux:error name="icon" />
                </div>
            </div>
            <div>
                <flux:input type="file" wire:model="file" :label="__('Or attach a file')" :description="__('PDF, ZIP, Markdown, images or Office files, up to 20 MB. Served privately.')" />
                @if ($editing?->hasFile())
                    <flux:checkbox wire:model="removeFile" class="mt-2" :label="__('Remove :file', ['file' => $editing->file_name])" />
                @endif
                <flux:error name="file" />
            </div>
            <flux:textarea wire:model="form.access_instructions" :label="__('Access instructions')" rows="2" :description="__('Optional, e.g. how to request an account. Do not paste passwords here.')" />

            <fieldset class="grid gap-5 sm:grid-cols-2">
                <flux:checkbox.group wire:model="form.roles" :label="__('Visible to roles')" :description="__('None selected: all roles.')">
                    @foreach ($roles as $role)
                        <flux:checkbox :value="$role->value" :label="$role->label()" />
                    @endforeach
                </flux:checkbox.group>
                <flux:checkbox.group wire:model="form.cohorts" :label="__('Visible to cohorts')" :description="__('None selected: all cohorts.')">
                    @forelse ($cohorts as $cohort)
                        <flux:checkbox :value="(string) $cohort->id" :label="$cohort->name" />
                    @empty
                        <flux:text size="sm">{{ __('No cohorts yet.') }}</flux:text>
                    @endforelse
                </flux:checkbox.group>
            </fieldset>

            <flux:radio.group wire:model="form.status" :label="__('Status')" variant="segmented" size="sm" class="w-fit">
                @foreach ($statuses as $option)
                    <flux:radio :value="$option->value" :label="$option->label()" />
                @endforeach
            </flux:radio.group>

            <div class="flex justify-end gap-2">
                <flux:modal.close><flux:button variant="ghost">{{ __('Cancel') }}</flux:button></flux:modal.close>
                <flux:button variant="primary" type="submit">{{ __('Save') }}</flux:button>
            </div>
        </form>
    </flux:modal>

    <flux:modal name="category-form" class="w-full max-w-md">
        <form wire:submit="saveCategory" class="space-y-5">
            <flux:heading size="lg">{{ $categoryId ? __('Edit category') : __('New category') }}</flux:heading>
            <flux:input wire:model="categoryForm.name" :label="__('Name')" required />
            <flux:error name="name" />
            <div class="grid gap-5 sm:grid-cols-2">
                <flux:input wire:model="categoryForm.icon" :label="__('Icon')" :description="__('Heroicon name')" />
                <flux:input wire:model="categoryForm.position" type="number" min="0" :label="__('Position')" />
            </div>
            <flux:error name="icon" />
            <flux:textarea wire:model="categoryForm.description" :label="__('Description')" rows="2" />
            <div class="flex justify-end gap-2">
                <flux:modal.close><flux:button variant="ghost">{{ __('Cancel') }}</flux:button></flux:modal.close>
                <flux:button variant="primary" type="submit">{{ __('Save') }}</flux:button>
            </div>
        </form>
    </flux:modal>
</div>
