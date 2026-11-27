<?php

namespace App\Livewire\Resources;

use App\Models\Resource;
use App\Models\ResourceCategory;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Url;
use Livewire\Component;

class Index extends Component
{
    #[Url(except: '')]
    public string $search = '';

    #[Url(except: '')]
    public string $category = '';

    public function mount(): void
    {
        $this->authorize('viewAny', Resource::class);
    }

    public function render(): View
    {
        $resources = Resource::query()
            ->visibleTo(Auth::user())
            ->with('category:id,name,icon,position')
            ->when($this->search !== '', fn ($q) => $q->where(fn ($q) => $q
                ->where('title', 'like', "%{$this->search}%")
                ->orWhere('description', 'like', "%{$this->search}%")))
            ->when($this->category !== '', fn ($q) => $q->where('resource_category_id', $this->category))
            ->orderBy('title')
            ->limit(300)
            ->get();

        return view('livewire.resources.index', [
            'groups' => $resources->sortBy(fn ($r) => [$r->category->position, $r->category->name])->groupBy('resource_category_id'),
            'categories' => ResourceCategory::whereHas('resources', fn ($q) => $q->visibleTo(Auth::user()))->orderBy('position')->get(['id', 'name']),
            'filtered' => $this->search !== '' || $this->category !== '',
        ])->title(__('Resource Center'));
    }
}
