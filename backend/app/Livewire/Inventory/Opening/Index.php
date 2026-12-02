<?php

namespace App\Livewire\Inventory\Opening;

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
        $access = app(Access::class);
        $values = ['status' => $this->status ?: null, 'search' => $this->search];
        if (session('crm.site_id')) {
            $values['site_id'] = session('crm.site_id');
        }
        $filters = app(InventoryFilters::class)->openings($values);
        $page = PageParameters::fromArray(['page' => $this->getPage(), 'per_page' => 20]);
        $result = app(OpeningQuery::class)->listing($actor, $filters, $page);
        $records = new LengthAwarePaginator($result['data'], $result['total'], $page->perPage, $page->page, ['path' => request()->url()]);

        return view('livewire.inventory.opening.index', ['records' => $records, 'canCreate' => $access->sites($actor)->contains(fn ($site) => $access->allows($actor, 'opening-balances.manage', $site->id) && $site->opening_status !== 'READY_TO_OPERATE')])->layout('layouts::app');
    }
}
