<?php

namespace App\Livewire\Inventory\Stock;

use App\Models\Site;
use App\Modules\Inventory\Queries\InventoryQuery;
use App\Support\Clock\Clock;
use App\Support\Http\PageParameters;
use Illuminate\Contracts\View\View;
use Illuminate\Pagination\LengthAwarePaginator;
use Livewire\Component;
use Livewire\WithPagination;

class Market extends Component
{
    use WithPagination;

    public function render(): View
    {
        $page = PageParameters::fromArray(['page' => $this->getPage(), 'per_page' => 20]);
        $result = app(InventoryQuery::class)->market(auth()->user(), [], $page);
        $rows = new LengthAwarePaginator($result['data'], $result['total'], $page->perPage, $page->page, ['path' => request()->url()]);

        return view('livewire.inventory.stock.market', ['records' => $rows, 'asOf' => app(Clock::class)->now()->setTimezone(new \DateTimeZone(config('crm.business_timezone')))->format('d/m/Y H:i:s'), 'siteLabels' => Site::query()->pluck('code', 'id')])->layout('layouts::app');
    }
}
