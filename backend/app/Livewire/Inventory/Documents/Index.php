<?php

namespace App\Livewire\Inventory\Documents;

use App\Livewire\Inventory\Concerns\FiltersReadSites;
use App\Models\Shift;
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
        $selected = session('crm.site_id');
        $operatingSite = is_string($selected) ? $sites->firstWhere('id', $selected) : null;
        $page = PageParameters::fromArray(['page' => $this->getPage(), 'per_page' => 20]);
        $query = app(StockDocumentQuery::class);
        $result = $query->listingForSites($actor, $this->kind, array_values($readSites->modelKeys()), $query->filters(['site_id' => $readSites->first()->id, 'search' => $this->search]), $page);
        $write = $operatingSite && ($this->kind === 'waste' ? $access->allows('wastage.create', $operatingSite->id)
            : ($access->allows('hold.create', $operatingSite->id) || $access->allows('hold.release', $operatingSite->id)));

        return view('livewire.inventory.documents.index', ['kind' => $this->kind, 'sites' => $sites, 'operatingSite' => $operatingSite,
            'records' => new LengthAwarePaginator($result['data'], $result['total'], $page->perPage, $page->page, ['path' => request()->url()]),
            'canCreate' => $write && $operatingSite->is_active && Shift::query()->where('site_id', $operatingSite->id)->where('status', 'OPEN')->exists()])->layout('layouts::app');
    }
}
