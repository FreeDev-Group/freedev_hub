<?php

namespace App\Livewire\Admin\Skills;

use App\Actions\Skills\DeleteSkill;
use App\Actions\Skills\DeleteSkillCategory;
use App\Actions\Skills\SaveSkill;
use App\Actions\Skills\SaveSkillCategory;
use App\Models\Skill;
use App\Models\SkillCategory;
use Flux\Flux;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Url;
use Livewire\Component;

class Index extends Component
{
    #[Url(except: '')]
    public string $search = '';

    #[Url(except: false)]
    public bool $showArchived = false;

    public ?int $categoryId = null;

    public string $categoryName = '';

    public string $categoryDescription = '';

    public ?int $skillId = null;

    public string $skillCategoryId = '';

    public string $skillName = '';

    public string $skillDescription = '';

    /** @var array{type: string, id: int}|null */
    public ?array $deleting = null;

    public function mount(): void
    {
        $this->authorize('manage', Skill::class);
    }

    public function editCategory(?int $id = null): void
    {
        $this->authorize('manage', Skill::class);
        $this->resetValidation();
        $category = $id ? SkillCategory::findOrFail($id) : null;

        $this->categoryId = $category?->id;
        $this->categoryName = (string) $category?->name;
        $this->categoryDescription = (string) $category?->description;
        Flux::modal('category-form')->show();
    }

    public function saveCategory(SaveSkillCategory $action): void
    {
        $this->authorize('manage', Skill::class);
        $this->resetErrorBag();

        $action->handle($this->categoryId ? SkillCategory::findOrFail($this->categoryId) : null, [
            'name' => $this->categoryName,
            'description' => $this->categoryDescription,
        ]);

        Flux::modal('category-form')->close();
        Flux::toast(__('Category saved.'), variant: 'success');
    }

    public function editSkill(?int $id = null, ?int $categoryId = null): void
    {
        $this->authorize('manage', Skill::class);
        $this->resetValidation();
        $skill = $id ? Skill::findOrFail($id) : null;

        $this->skillId = $skill?->id;
        $this->skillCategoryId = (string) ($skill?->skill_category_id ?? $categoryId);
        $this->skillName = (string) $skill?->name;
        $this->skillDescription = (string) $skill?->description;
        Flux::modal('skill-form')->show();
    }

    public function saveSkill(SaveSkill $action): void
    {
        $this->authorize('manage', Skill::class);
        $this->resetErrorBag();

        $action->handle($this->skillId ? Skill::findOrFail($this->skillId) : null, [
            'skill_category_id' => $this->skillCategoryId === '' ? null : (int) $this->skillCategoryId,
            'name' => $this->skillName,
            'description' => $this->skillDescription,
        ]);

        Flux::modal('skill-form')->close();
        Flux::toast(__('Skill saved.'), variant: 'success');
    }

    public function toggleArchive(int $id): void
    {
        $this->authorize('manage', Skill::class);
        $skill = Skill::findOrFail($id);
        $skill->update(['archived_at' => $skill->isArchived() ? null : now()]);

        Flux::toast($skill->isArchived() ? __('Skill archived.') : __('Skill restored.'), variant: 'success');
    }

    public function confirmDelete(string $type, int $id): void
    {
        $this->resetErrorBag();
        $this->deleting = ['type' => $type === 'category' ? 'category' : 'skill', 'id' => $id];
        Flux::modal('confirm-catalog-delete')->show();
    }

    public function delete(DeleteSkillCategory $deleteCategory, DeleteSkill $deleteSkill): void
    {
        $this->authorize('manage', Skill::class);
        $this->resetErrorBag();
        Flux::modal('confirm-catalog-delete')->close();

        $this->deleting['type'] === 'category'
            ? $deleteCategory->handle(SkillCategory::findOrFail($this->deleting['id']))
            : $deleteSkill->handle(Skill::findOrFail($this->deleting['id']));

        Flux::toast(__('Deleted.'), variant: 'success');
        $this->deleting = null;
    }

    public function render(): View
    {
        $categories = SkillCategory::query()
            ->with(['skills' => fn ($q) => $q
                ->when(! $this->showArchived, fn ($q) => $q->available())
                ->when($this->search !== '', fn ($q) => $q->where('name', 'like', "%{$this->search}%"))
                ->withCount('assessments')
                ->orderBy('name')])
            ->orderBy('position')
            ->get()
            ->when($this->search !== '', fn ($c) => $c->filter(fn ($cat) => $cat->skills->isNotEmpty()));

        $deletingName = match ($this->deleting['type'] ?? null) {
            'category' => SkillCategory::find($this->deleting['id'])?->name,
            'skill' => Skill::find($this->deleting['id'])?->name,
            default => null,
        };

        return view('livewire.admin.skills.index', [
            'categories' => $categories,
            'allCategories' => SkillCategory::orderBy('position')->get(['id', 'name']),
            'deletingName' => $deletingName,
        ])->title(__('Skills'));
    }
}
