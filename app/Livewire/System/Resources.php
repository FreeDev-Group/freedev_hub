<?php

namespace App\Livewire\System;

use App\Actions\System\SaveResource;
use App\Actions\System\SaveResourceCategory;
use App\Enums\ResourceStatus;
use App\Enums\Role;
use App\Models\Cohort;
use App\Models\Resource;
use App\Models\ResourceCategory;
use Flux\Flux;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithFileUploads;
use Livewire\WithPagination;

class Resources extends Component
{
    use WithFileUploads, WithPagination;

    #[Url(except: '')]
    public string $search = '';

    #[Url(except: '')]
    public string $status = '';

    #[Url(except: '')]
    public string $category = '';

    public ?int $editingId = null;

    /** @var array<string, mixed> */
    public array $form = [];

    public $file = null;

    public bool $removeFile = false;

    public ?int $categoryId = null;

    /** @var array<string, mixed> */
    public array $categoryForm = ['name' => '', 'icon' => 'folder', 'description' => '', 'position' => 0];

    /** Opens the creation form on load (?new=1, used by quick actions). */
    #[Locked]
    public bool $openOnLoad = false;

    public function mount(): void
    {
        $this->authorize('manage', Resource::class);
        $this->resetForm();
        $this->openOnLoad = request()->boolean('new') && ResourceCategory::exists();
    }

    public function updated(string $property): void
    {
        if (in_array($property, ['search', 'status', 'category'], true)) {
            $this->resetPage();
        }
    }

    public function create(): void
    {
        $this->openOnLoad = false;
        $this->authorize('manage', Resource::class);
        $this->resetForm();
        Flux::modal('resource-form')->show();
    }

    public function edit(int $id): void
    {
        $this->authorize('manage', Resource::class);
        $resource = Resource::with('visibilities')->findOrFail($id);
        $this->resetForm();

        $this->editingId = $resource->id;
        $this->form = [
            'resource_category_id' => (string) $resource->resource_category_id,
            'title' => $resource->title,
            'description' => (string) $resource->description,
            'icon' => (string) $resource->icon,
            'url' => (string) $resource->url,
            'access_instructions' => (string) $resource->access_instructions,
            'status' => $resource->status->value,
            'roles' => $resource->visibilityValues(Resource::VISIBILITY_ROLE),
            'cohorts' => $resource->visibilityValues(Resource::VISIBILITY_COHORT),
        ];
        Flux::modal('resource-form')->show();
    }

    public function save(SaveResource $action): void
    {
        $this->authorize('manage', Resource::class);
        $this->resetErrorBag();

        $resource = $this->editingId ? Resource::findOrFail($this->editingId) : null;
        $action->handle(Auth::user(), $resource, $this->form, $this->file, $this->removeFile);

        Flux::modal('resource-form')->close();
        Flux::toast($resource ? __('Resource updated.') : __('Resource created.'), variant: 'success');
        $this->resetForm();
    }

    public function editCategory(?int $id = null): void
    {
        $this->authorize('manage', Resource::class);
        $this->resetValidation();
        $category = $id ? ResourceCategory::findOrFail($id) : null;
        $this->categoryId = $category?->id;
        $this->categoryForm = $category
            ? ['name' => $category->name, 'icon' => $category->icon, 'description' => (string) $category->description, 'position' => $category->position]
            : ['name' => '', 'icon' => 'folder', 'description' => '', 'position' => ResourceCategory::max('position') + 1];
        Flux::modal('category-form')->show();
    }

    public function saveCategory(SaveResourceCategory $action): void
    {
        $this->authorize('manage', Resource::class);
        $this->resetErrorBag();
        $action->handle(Auth::user(), $this->categoryId ? ResourceCategory::findOrFail($this->categoryId) : null, $this->categoryForm);
        Flux::modal('category-form')->close();
        Flux::toast(__('Category saved.'), variant: 'success');
    }

    public function deleteCategory(int $id, SaveResourceCategory $action): void
    {
        $this->authorize('manage', Resource::class);
        $this->resetErrorBag();
        $action->delete(Auth::user(), ResourceCategory::findOrFail($id));
        Flux::toast(__('Category deleted.'), variant: 'success');
    }

    protected function resetForm(): void
    {
        $this->reset('editingId', 'file', 'removeFile');
        $this->form = [
            'resource_category_id' => (string) (ResourceCategory::orderBy('position')->value('id') ?? ''),
            'title' => '', 'description' => '', 'icon' => '', 'url' => '', 'access_instructions' => '',
            'status' => ResourceStatus::Draft->value, 'roles' => [], 'cohorts' => [],
        ];
        $this->resetValidation();
    }

    public function render(): View
    {
        return view('livewire.system.resources', [
            'resources' => Resource::query()
                ->with(['category:id,name', 'visibilities'])
                ->when($this->search !== '', fn ($q) => $q->where('title', 'like', "%{$this->search}%"))
                ->when(ResourceStatus::tryFrom($this->status), fn ($q, $s) => $q->where('status', $s))
                ->when($this->category !== '', fn ($q) => $q->where('resource_category_id', $this->category))
                ->latest('updated_at')
                ->paginate(15),
            'categories' => ResourceCategory::withCount('resources')->orderBy('position')->orderBy('name')->get(),
            'statuses' => ResourceStatus::cases(),
            'roles' => Role::cases(),
            'cohorts' => Cohort::orderByDesc('starts_on')->get(['id', 'name']),
            'editing' => $this->editingId ? Resource::find($this->editingId) : null,
            'filtered' => $this->search !== '' || $this->status !== '' || $this->category !== '',
        ])->title(__('Resource Center'));
    }
}
