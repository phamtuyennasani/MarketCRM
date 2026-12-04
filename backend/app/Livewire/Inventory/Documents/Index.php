<?php

namespace App\Livewire\Inventory\Documents;

use App\Livewire\Inventory\Concerns\FiltersReadSites;
use App\Modules\Identity\Access;
use App\Modules\Inventory\Queries\StockDocumentQuery;
use App\Support\Http\PageParameters;
use Illuminate\Contracts\View\View;
use Illuminate\Pagination\LengthAwarePaginator;
use Livewire\Component;
use Livewire\WithPagination;

abstract class Index extends Component
{
    use FiltersReadSites;
    use WithPagination;

    protected string $kind = 'waste';

    public string $search = '';

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function render(): View
    {
        $actor = auth()->user();
        $access = app(Access::class)->siteAccess($actor, false);
        $sites = $access->sitesWith(['stock.view', 'shifts.view']);
        abort_if($sites->isEmpty(), 403);
        $readSites = $this->filteredReadSites($sites);
        $creationSites = $sites->filter(fn ($site) => $site->is_active && ($this->kind === 'waste'
            ? $access->allows('wastage.create', $site->id)
            : ($access->allows('hold.create', $site->id) || $access->allows('hold.release', $site->id))));
        $page = PageParameters::fromArray(['page' => $this->getPage(), 'per_page' => 20]);
        $query = app(StockDocumentQuery::class);
        $result = $query->listingForSites($actor, $this->kind, array_values($readSites->modelKeys()), $query->filters(['site_id' => $readSites->first()->id, 'search' => $this->search]), $page);

        return view('livewire.inventory.documents.index', ['kind' => $this->kind, 'sites' => $sites, 'creationSites' => $creationSites,
            'records' => new LengthAwarePaginator($result['data'], $result['total'], $page->perPage, $page->page, ['path' => request()->url()]),
            'canCreate' => $creationSites->isNotEmpty()])->layout('layouts::app');
    }
}
