<?php

namespace App\Livewire\Inventory\Opening;

use App\Livewire\Inventory\Concerns\FiltersReadSites;
use App\Modules\Identity\Access;
use App\Modules\Inventory\Queries\InventoryFilters;
use App\Modules\Inventory\Queries\OpeningQuery;
use App\Support\Http\PageParameters;
use Illuminate\Contracts\View\View;
use Illuminate\Pagination\LengthAwarePaginator;
use Livewire\Component;
use Livewire\WithPagination;

class Index extends Component
{
    use FiltersReadSites;
    use WithPagination;

    public string $status = '';

    public string $search = '';

    public function updatedStatus(): void
    {
        $this->resetPage();
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function render(): View
    {
        $actor = auth()->user();
        $access = app(Access::class)->siteAccess($actor, false);
        $sites = $access->sites->filter(fn ($site) => $access->allows('opening-balances.manage', $site->id) || $access->allows('stock.view', $site->id));
        abort_if($sites->isEmpty(), 403);
        $this->filteredReadSites($sites);
        $values = ['status' => $this->status ?: null, 'search' => $this->search];
        if ($this->siteFilter !== '') {
            $values['site_id'] = strtolower($this->siteFilter);
        }
        $filters = app(InventoryFilters::class)->openings($values);
        $page = PageParameters::fromArray(['page' => $this->getPage(), 'per_page' => 20]);
        $result = app(OpeningQuery::class)->listing($actor, $filters, $page);
        $records = new LengthAwarePaginator($result['data'], $result['total'], $page->perPage, $page->page, ['path' => request()->url()]);

        return view('livewire.inventory.opening.index', ['records' => $records, 'sites' => $sites, 'canCreate' => $sites->contains(fn ($site) => $site->is_active && $access->allows('opening-balances.manage', $site->id) && $site->opening_status !== 'READY_TO_OPERATE')])->layout('layouts::app');
    }
}
