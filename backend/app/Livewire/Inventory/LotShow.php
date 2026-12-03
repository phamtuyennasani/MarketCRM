<?php

namespace App\Livewire\Inventory;

use App\Livewire\Inventory\Concerns\FiltersReadSites;
use App\Modules\Inventory\Queries\InventoryQuery;
use App\Support\Http\PageParameters;
use Illuminate\Contracts\View\View;
use Illuminate\Pagination\LengthAwarePaginator;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\WithPagination;

class LotShow extends Component
{
    use FiltersReadSites;
    use WithPagination;

    #[Locked]
    public string $lotId;

    #[Locked]
    public string $siteId;

    public function mount(string $lot): void
    {
        $this->lotId = $lot;
    }

    public function render(): View
    {
        $query = app(InventoryQuery::class);
        $sites = $query->relatedSites(auth()->user(), $this->lotId);
        $site = $this->filteredReadSites($sites)->first();
        $this->siteId = $site->id;
        $entry = $query->lot(auth()->user(), $this->lotId, $this->siteId);
        $page = PageParameters::fromArray(['page' => $this->getPage(), 'per_page' => 20]);
        $history = $query->movements(auth()->user(), ['site_id' => $this->siteId, 'lot_id' => $this->lotId], $page);
        $rows = new LengthAwarePaginator($history['data'], $history['total'], $page->perPage, $page->page, ['path' => request()->url()]);

        return view('livewire.inventory.lot-show', ['entry' => $entry, 'movements' => $rows, 'sites' => $sites, 'selectedSite' => $site])->layout('layouts::app');
    }
}
