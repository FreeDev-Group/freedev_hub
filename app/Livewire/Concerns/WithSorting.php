<?php

namespace App\Livewire\Concerns;

use Illuminate\Database\Eloquent\Builder;
use Livewire\Attributes\Url;

/**
 * Whitelisted, URL-persisted column sorting for Livewire listings.
 *
 * Components declare sortableColumns() (key => database column) and call
 * applySorting() on their query. Unknown keys are ignored.
 */
trait WithSorting
{
    #[Url(as: 'sort', except: '')]
    public string $sortBy = '';

    #[Url(as: 'dir', except: 'asc')]
    public string $sortDirection = 'asc';

    /**
     * @return array<string, string>
     */
    abstract protected function sortableColumns(): array;

    public function sort(string $column): void
    {
        if (! array_key_exists($column, $this->sortableColumns())) {
            return;
        }

        $this->sortDirection = $this->sortBy === $column && $this->sortDirection === 'asc' ? 'desc' : 'asc';
        $this->sortBy = $column;

        if (method_exists($this, 'resetPage')) {
            $this->resetPage();
        }
    }

    /**
     * @template TModel of \Illuminate\Database\Eloquent\Model
     *
     * @param  Builder<TModel>  $query
     * @return Builder<TModel>
     */
    protected function applySorting(Builder $query, string $defaultColumn, string $defaultDirection = 'asc'): Builder
    {
        $columns = $this->sortableColumns();
        $direction = $this->sortDirection === 'desc' ? 'desc' : 'asc';

        if (isset($columns[$this->sortBy])) {
            return $query->reorder()->orderBy($columns[$this->sortBy], $direction);
        }

        return $query->orderBy($defaultColumn, $defaultDirection);
    }
}
