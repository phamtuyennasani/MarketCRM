<?php

namespace App\Livewire\Inventory\Stock;

use App\Livewire\Inventory\Concerns\FiltersReadSites;
use App\Modules\Identity\Access;
use App\Modules\Inventory\Queries\InventoryFilters;
use App\Modules\Inventory\Queries\InventoryQuery;
use App\Support\Http\PageParameters;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Livewire\Component;
use Livewire\WithPagination;

class Index extends Component
{
    use FiltersReadSites;
    use WithPagination;

    public string $condition = '';

    public string $asOf = '';

    public string $tab = 'balances';

    public function updatedCondition(): void
    {
        $this->resetPage();
    }

    public function updatedAsOf(): void
    {
        $this->resetPage();
    }

    public function updatedTab(): void
    {
        $this->resetPage();
    }

    public function render(): View
    {
        $actor = auth()->user();
        $sites = app(Access::class)->siteAccess($actor, false)->sitesWith(['stock.view']);
        abort_if($sites->isEmpty(), 403);
        $selected = $this->filteredReadSites($sites);
        $result = ['data' => [], 'total' => 0];
        $page = PageParameters::fromArray(['page' => $this->getPage(), 'per_page' => 20]);
        $error = '';
        try {
            $filters = ['site_id' => $selected->first()->id, 'condition' => $this->condition ?: null];
            if ($this->asOf !== '') {
                Validator::make(['as_of' => $this->asOf], ['as_of' => ['date_format:Y-m-d\\TH:i,Y-m-d\\TH:i:s']], ['as_of.date_format' => 'Ngày giờ tra cứu không hợp lệ.'])->validate();
                $filters['as_of'] = CarbonImmutable::parse($this->asOf, config('crm.business_timezone'))->utc()->format('Y-m-d\TH:i:s.u\Z');
            }
            $filters = app(InventoryFilters::class)->stock($filters);
            $method = $this->tab === 'movements' ? 'movementsForSites' : 'balancesForSites';
            $result = app(InventoryQuery::class)->{$method}($actor, array_values($selected->modelKeys()), $filters, $page);
        } catch (ValidationException $exception) {
            $error = $exception->validator->errors()->first();
        }
        $rows = new LengthAwarePaginator($result['data'], $result['total'], $page->perPage, $page->page, ['path' => request()->url()]);

        return view('livewire.inventory.stock.index', ['records' => $rows, 'sites' => $sites, 'filterError' => $error])->layout('layouts::app');
    }
}
