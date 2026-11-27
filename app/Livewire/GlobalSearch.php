<?php

namespace App\Livewire;

use App\Services\Search\GlobalSearch as SearchService;
use App\Support\Navigation;
use App\Support\QuickActions;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Livewire\Component;

/**
 * Command palette (Ctrl/Cmd+K): authorized records, pages and quick actions.
 */
class GlobalSearch extends Component
{
    public string $query = '';

    public function updatedQuery(): void
    {
        $this->query = Str::limit($this->query, 100, '');
    }

    public function render(SearchService $search): View
    {
        $user = Auth::user();
        $term = trim($this->query);

        $pages = collect(Navigation::for($user))->flatten(1)
            ->map(fn (array $item) => ['title' => $item['label'], 'subtitle' => __('Go to page'), 'url' => route($item['route']), 'icon' => $item['icon']]);
        $actions = collect(QuickActions::for($user))
            ->map(fn (array $a) => ['title' => $a['label'], 'subtitle' => __('Quick action'), 'url' => $a['url'], 'icon' => $a['icon']]);

        $matches = fn ($items) => $items
            ->filter(fn ($i) => $term === '' || Str::contains($i['title'], $term, ignoreCase: true))
            ->values()->all();

        $groups = $term === '' ? [] : $search->search($user, $term);

        foreach ([['actions', __('Quick actions'), $actions], ['pages', __('Pages'), $pages]] as [$key, $label, $items]) {
            if ($found = $matches($items)) {
                $groups[] = ['key' => $key, 'label' => $label, 'items' => $term === '' ? array_slice($found, 0, 8) : $found];
            }
        }

        return view('livewire.global-search', [
            'groups' => $groups,
            'term' => $term,
            'tooShort' => $term !== '' && mb_strlen($term) < SearchService::MIN_LENGTH,
        ]);
    }
}
