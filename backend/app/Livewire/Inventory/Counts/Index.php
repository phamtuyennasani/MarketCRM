<?php

namespace App\Livewire\Inventory\Counts;

use App\Livewire\Inventory\Concerns\FiltersReadSites;
use App\Modules\Identity\Access;
use App\Modules\Inventory\Queries\StockCountQuery;
use App\Support\Crm\OfficeChannel;
use App\Support\Http\PageParameters;
use Illuminate\Contracts\View\View;
use Illuminate\Pagination\LengthAwarePaginator;
use Livewire\Component;
use Livewire\WithPagination;

class Index extends Component
{
    use FiltersReadSites, WithPagination;

    public string $search = '';

    public string $status = '';

    public function updated(string $property): void
    {
        if (in_array($property, ['search', 'status'], true)) {
            $this->resetPage();
        }
    }

    public function prepareBegin(): void
    {
        OfficeChannel::fieldOnly();
    }

    public function begin(): void
    {
        OfficeChannel::fieldOnly();
    }

    public function cancelBegin(): void
    {
        OfficeChannel::fieldOnly();
    }

    public function lookupResult(): void
    {
        OfficeChannel::fieldOnly();
    }

    public function render(): View
    {
        $actor = auth()->user();
        $access = app(Access::class)->siteAccess($actor, false);
        $sites = $access->sitesWith(['stock.view', 'shifts.view']);
        abort_if($sites->isEmpty(), 403);
        $readSites = $this->filteredReadSites($sites);
        $page = PageParameters::fromArray(['page' => $this->getPage(), 'per_page' => 20]);
        $query = app(StockCountQuery::class);
        $result = $query->listingForSites($actor, array_values($readSites->modelKeys()), $query->filters(['site_id' => $readSites->first()->id, 'search' => $this->search, 'status' => $this->status ?: null]), $page);

        return view('livewire.inventory.counts.index', ['sites' => $sites,
            'records' => new LengthAwarePaginator($result['data'], $result['total'], $page->perPage, $page->page, ['path' => request()->url()]),
            'canBegin' => false])->layout('layouts::app');
    }
}
