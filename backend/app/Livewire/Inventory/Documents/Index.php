<?php

namespace App\Livewire\Inventory\Documents;

use App\Models\Shift;
use App\Modules\Identity\Access;
use App\Modules\Inventory\Queries\StockDocumentQuery;
use App\Modules\Inventory\StockCountAccess;
use App\Support\Http\PageParameters;
use Illuminate\Contracts\View\View;
use Illuminate\Pagination\LengthAwarePaginator;
use Livewire\Component;
use Livewire\WithPagination;

abstract class Index extends Component
{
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
        $access = app(Access::class);
        $sites = $access->sites($actor, false)->filter(fn ($site) => $access->allows($actor, 'stock.view', $site->id) && $access->allows($actor, 'shifts.view', $site->id));
        abort_if($sites->isEmpty(), 403);
        $selected = session('crm.site_id');
        $site = is_string($selected) ? $sites->firstWhere('id', $selected) : null;
        if (is_string($selected) && $site === null) {
            app(StockCountAccess::class)->site($actor, $selected);
        }
        $page = PageParameters::fromArray(['page' => $this->getPage(), 'per_page' => 20]);
        $result = ['data' => [], 'total' => 0];
        if ($site) {
            $query = app(StockDocumentQuery::class);
            $result = $query->listing($actor, $this->kind, $query->filters(['site_id' => $site->id, 'search' => $this->search]), $page);
        }
        $write = $site && ($this->kind === 'waste' ? $access->allows($actor, 'wastage.create', $site->id)
            : ($access->allows($actor, 'hold.create', $site->id) || $access->allows($actor, 'hold.release', $site->id)));

        return view('livewire.inventory.documents.index', ['kind' => $this->kind, 'selectedSite' => $site,
            'records' => new LengthAwarePaginator($result['data'], $result['total'], $page->perPage, $page->page, ['path' => request()->url()]),
            'canCreate' => $write && $site->is_active && Shift::query()->where('site_id', $site->id)->where('status', 'OPEN')->exists()])->layout('layouts::app');
    }
}
