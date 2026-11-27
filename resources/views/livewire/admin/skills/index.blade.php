<div>
    <x-ui.page-header :heading="__('Skills')" :description="__('The competency framework used for assessments and training.')">
        <x-slot:actions>
            <flux:button icon="folder-plus" wire:click="editCategory">{{ __('New category') }}</flux:button>
            <flux:button variant="primary" icon="plus" wire:click="editSkill" :disabled="$allCategories->isEmpty()">{{ __('New skill') }}</flux:button>
        </x-slot:actions>
    </x-ui.page-header>

    <div class="mb-4 flex flex-col gap-3 sm:flex-row sm:items-center">
        <flux:input wire:model.live.debounce.300ms="search" icon="magnifying-glass" :placeholder="__('Search skills')" class="sm:max-w-xs" :aria-label="__('Search')" clearable />
        <flux:switch wire:model.live="showArchived" :label="__('Show archived')" />
    </div>

    @error('catalog')
        <flux:callout variant="danger" icon="exclamation-triangle" class="mb-4" :heading="$message" />
    @enderror

    @if ($categories->isEmpty())
        <x-ui.panel :padded="false">
            @if ($search !== '')
                <x-ui.empty-state icon="magnifying-glass" :heading="__('No matching skills')" :description="__('Try a different search.')" />
            @else
                <x-ui.empty-state icon="puzzle-piece" :heading="__('No skill categories yet')" :description="__('Start with categories such as Backend, Frontend or Soft skills, then add skills to each.')">
                    <flux:button size="sm" icon="folder-plus" wire:click="editCategory">{{ __('New category') }}</flux:button>
                </x-ui.empty-state>
            @endif
        </x-ui.panel>
    @else
        <div class="space-y-6">
            @foreach ($categories as $category)
                <x-ui.panel :heading="$category->name" :description="$category->description" :padded="false" wire:key="category-{{ $category->id }}">
                    <x-slot:actions>
                        <flux:button size="sm" variant="ghost" icon="plus" wire:click="editSkill(null, {{ $category->id }})">{{ __('Add skill') }}</flux:button>
                        <flux:dropdown position="bottom" align="end">
                            <flux:button size="sm" variant="ghost" icon="ellipsis-horizontal" :aria-label="__('Actions for :name', ['name' => $category->name])" />
                            <flux:menu>
                                <flux:menu.item icon="pencil-square" wire:click="editCategory({{ $category->id }})">{{ __('Edit') }}</flux:menu.item>
                                <flux:menu.item icon="trash" variant="danger" wire:click="confirmDelete('category', {{ $category->id }})">{{ __('Delete') }}</flux:menu.item>
                            </flux:menu>
                        </flux:dropdown>
                    </x-slot:actions>

                    @if ($category->skills->isEmpty())
                        <flux:text size="sm" class="px-5 py-4">{{ __('No skills in this category yet.') }}</flux:text>
                    @else
                        <ul class="divide-y divide-zinc-100 dark:divide-zinc-800">
                            @foreach ($category->skills as $skill)
                                <li class="flex items-center gap-4 px-5 py-3" wire:key="skill-{{ $skill->id }}">
                                    <div class="min-w-0 flex-1">
                                        <div class="flex items-center gap-2">
                                            <span @class(['text-sm font-medium', 'text-zinc-900 dark:text-white' => ! $skill->isArchived(), 'text-zinc-400' => $skill->isArchived()])>{{ $skill->name }}</span>
                                            @if ($skill->isArchived())
                                                <flux:badge size="sm">{{ __('Archived') }}</flux:badge>
                                            @endif
                                        </div>
                                        @if ($skill->description)
                                            <div class="truncate text-xs text-zinc-500 dark:text-zinc-400">{{ $skill->description }}</div>
                                        @endif
                                    </div>
                                    <span class="hidden text-xs text-zinc-500 tabular-nums sm:inline">{{ trans_choice(':count assessment|:count assessments', $skill->assessments_count) }}</span>
                                    <flux:dropdown position="bottom" align="end">
                                        <flux:button size="sm" variant="ghost" icon="ellipsis-horizontal" :aria-label="__('Actions for :name', ['name' => $skill->name])" />
                                        <flux:menu>
                                            <flux:menu.item icon="pencil-square" wire:click="editSkill({{ $skill->id }})">{{ __('Edit') }}</flux:menu.item>
                                            <flux:menu.item :icon="$skill->isArchived() ? 'arrow-uturn-left' : 'archive-box'" wire:click="toggleArchive({{ $skill->id }})">
                                                {{ $skill->isArchived() ? __('Restore') : __('Archive') }}
                                            </flux:menu.item>
                                            <flux:menu.separator />
                                            <flux:menu.item icon="trash" variant="danger" wire:click="confirmDelete('skill', {{ $skill->id }})">{{ __('Delete') }}</flux:menu.item>
                                        </flux:menu>
                                    </flux:dropdown>
                                </li>
                            @endforeach
                        </ul>
                    @endif
                </x-ui.panel>
            @endforeach
        </div>
    @endif

    <flux:modal name="category-form" class="w-full max-w-lg">
        <form wire:submit="saveCategory" class="space-y-5">
            <flux:heading size="lg">{{ $categoryId ? __('Edit category') : __('New category') }}</flux:heading>
            <flux:input wire:model="categoryName" :label="__('Name')" required />
            <flux:error name="name" />
            <flux:textarea wire:model="categoryDescription" :label="__('Description')" rows="2" />
            <div class="flex justify-end gap-2">
                <flux:modal.close><flux:button variant="ghost">{{ __('Cancel') }}</flux:button></flux:modal.close>
                <flux:button variant="primary" type="submit">{{ __('Save') }}</flux:button>
            </div>
        </form>
    </flux:modal>

    <flux:modal name="skill-form" class="w-full max-w-lg">
        <form wire:submit="saveSkill" class="space-y-5">
            <flux:heading size="lg">{{ $skillId ? __('Edit skill') : __('New skill') }}</flux:heading>
            <flux:select wire:model="skillCategoryId" :label="__('Category')">
                <flux:select.option value="">{{ __('Select a category') }}</flux:select.option>
                @foreach ($allCategories as $option)
                    <flux:select.option :value="$option->id">{{ $option->name }}</flux:select.option>
                @endforeach
            </flux:select>
            <flux:error name="skill_category_id" />
            <flux:input wire:model="skillName" :label="__('Name')" required />
            <flux:error name="name" />
            <flux:textarea wire:model="skillDescription" :label="__('Description')" rows="2" />
            <div class="flex justify-end gap-2">
                <flux:modal.close><flux:button variant="ghost">{{ __('Cancel') }}</flux:button></flux:modal.close>
                <flux:button variant="primary" type="submit">{{ __('Save') }}</flux:button>
            </div>
        </form>
    </flux:modal>

    <x-ui.confirm-dialog name="confirm-catalog-delete" :heading="__('Delete :name?', ['name' => $deletingName])" :description="__('This cannot be undone. Items used by assessments or training cannot be deleted; archive them instead.')">
        <flux:button variant="danger" wire:click="delete">{{ __('Delete') }}</flux:button>
    </x-ui.confirm-dialog>
</div>
