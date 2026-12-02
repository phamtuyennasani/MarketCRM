<?php

namespace App\Livewire\Inventory\Stock;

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
        $access = app(Access::class);
        $actor = auth()->user();
        abort_unless($access->sites($actor, false)->contains(fn ($site) => $access->allows($actor, 'stock.view', $site->id)), 403);
        $siteId = session('crm.site_id');
        $result = ['data' => [], 'total' => 0];
        $page = PageParameters::fromArray(['page' => $this->getPage(), 'per_page' => 20]);
        $error = '';
        if (is_string($siteId)) {
            try {
                $filters = ['site_id' => $siteId, 'condition' => $this->condition ?: null];
                if ($this->asOf !== '') {
                    Validator::make(['as_of' => $this->asOf], ['as_of' => ['date_format:Y-m-d\\TH:i,Y-m-d\\TH:i:s']], ['as_of.date_format' => 'Ngày giờ tra cứu không hợp lệ.'])->validate();
                    $filters['as_of'] = CarbonImmutable::parse($this->asOf, config('crm.business_timezone'))->utc()->format('Y-m-d\TH:i:s.u\Z');
                }
                $filters = app(InventoryFilters::class)->stock($filters);
                $method = $this->tab === 'movements' ? 'movements' : 'balances';
                $result = app(InventoryQuery::class)->{$method}($actor, $filters, $page);
            } catch (ValidationException $exception) {
                $error = $exception->validator->errors()->first();
            }
        }
        $rows = new LengthAwarePaginator($result['data'], $result['total'], $page->perPage, $page->page, ['path' => request()->url()]);

        return view('livewire.inventory.stock.index', ['records' => $rows, 'siteId' => $siteId, 'filterError' => $error])->layout('layouts::app');
    }
}
