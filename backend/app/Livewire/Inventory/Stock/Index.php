<?php

namespace App\Livewire\Inventory\Stock;

use App\Livewire\Inventory\Concerns\FiltersReadSites;
use App\Models\Site;
use App\Models\User;
use App\Modules\Identity\Access;
use App\Modules\Inventory\Queries\InventoryFilters;
use App\Modules\Inventory\Queries\InventoryQuery;
use App\Support\Crm\Presentation;
use App\Support\Http\PageParameters;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

class Index extends Component
{
    use FiltersReadSites;
    use WithPagination;

    #[Url]
    public string $condition = '';

    #[Url(as: 'as_of')]
    public string $asOf = '';

    #[Url]
    public string $search = '';

    public string $tab = 'balances';

    #[Locked]
    public string $detailSiteId = '';

    #[Locked]
    public string $detailProductId = '';

    public function updatedSiteFilter(): void
    {
        $this->resetFiltersPage();
    }

    public function updatedCondition(): void
    {
        $this->resetFiltersPage();
    }

    public function updatedAsOf(): void
    {
        $this->resetFiltersPage();
    }

    public function updatedSearch(): void
    {
        $this->resetFiltersPage();
    }

    public function updatedTab(): void
    {
        $this->resetPage();
    }

    public function clearFilters(): void
    {
        $this->reset('siteFilter', 'condition', 'asOf', 'search');
        $this->resetFiltersPage();
    }

    public function showDetails(string $siteId, string $productId): void
    {
        abort_unless(Presentation::enabled('stock'), 404);
        $values = Validator::make(['site_id' => $siteId, 'product_id' => $productId], [
            'site_id' => ['required', 'uuid'],
            'product_id' => ['required', 'uuid'],
        ])->validate();
        $siteId = strtolower($values['site_id']);
        $productId = strtolower($values['product_id']);
        $actor = auth()->user();
        $selected = $this->filteredReadSites($this->readSites($actor));
        abort_unless($selected->contains('id', $siteId), 403);
        $filters = [...$this->filters($siteId), 'product_id' => $productId];
        $result = app(InventoryQuery::class)->productBalancesForSites($actor, [$siteId], $filters, PageParameters::fromArray(['per_page' => 1]));
        abort_if($result['total'] === 0, 404);
        $this->detailSiteId = $siteId;
        $this->detailProductId = $productId;
        $this->resetPage('lotsPage');
        $this->resetPage('historyPage');
    }

    public function closeDetails(bool $restoreFocus = true): void
    {
        $trigger = $this->detailSiteId.'/'.$this->detailProductId;
        $this->reset('detailSiteId', 'detailProductId');
        $this->resetPage('lotsPage');
        $this->resetPage('historyPage');
        if ($restoreFocus) {
            $this->dispatch('stock-detail-closed', key: $trigger);
        }
    }

    public function render(): View
    {
        $actor = auth()->user();
        $sites = $this->readSites($actor);
        $selected = $this->filteredReadSites($sites);
        $result = ['data' => [], 'total' => 0, 'summary' => ['qty' => '0.000', 'sellable_qty' => '0.000', 'hold_qty' => '0.000']];
        $page = PageParameters::fromArray(['page' => $this->getPage(), 'per_page' => 20]);
        $error = '';
        $detail = null;
        try {
            $filters = $this->filters($selected->first()->id);
            $method = Presentation::enabled('stock') ? 'productBalancesForSites' : ($this->tab === 'movements' ? 'movementsForSites' : 'balancesForSites');
            $result = app(InventoryQuery::class)->{$method}($actor, array_values($selected->modelKeys()), $filters, $page);
            if (Presentation::enabled('stock') && $this->detailSiteId !== '' && $this->detailProductId !== '') {
                abort_unless($selected->contains('id', $this->detailSiteId), 403);
                $detail = $this->details($actor, $filters);
            }
        } catch (ValidationException $exception) {
            $error = $exception->validator->errors()->first();
        }
        $rows = new LengthAwarePaginator($result['data'], $result['total'], $page->perPage, $page->page, ['path' => request()->url()]);

        return view(Presentation::view('livewire.inventory.stock.index', 'stock'), [
            'records' => $rows,
            'sites' => $sites,
            'summary' => $result['summary'] ?? null,
            'detail' => $detail,
            'filterError' => $error,
        ])->layout('layouts::app');
    }

    private function resetFiltersPage(): void
    {
        $this->resetPage();
        $this->closeDetails(false);
    }

    /** @return Collection<int, Site> */
    private function readSites(User $actor): Collection
    {
        $sites = app(Access::class)->siteAccess($actor, false)->sitesWith(['stock.view']);
        abort_if($sites->isEmpty(), 403);

        return $sites;
    }

    /** @return array<string, mixed> */
    private function filters(string $siteId): array
    {
        Validator::make(['search' => $this->search], ['search' => ['string', 'max:120']], ['search.max' => 'Từ khóa tìm kiếm không được vượt quá 120 ký tự.'])->validate();
        $filters = ['site_id' => $siteId, 'condition' => $this->condition ?: null];
        if ($this->asOf !== '') {
            Validator::make(['as_of' => $this->asOf], ['as_of' => ['date_format:Y-m-d\\TH:i,Y-m-d\\TH:i:s']], ['as_of.date_format' => 'Ngày giờ tra cứu không hợp lệ.'])->validate();
            $filters['as_of'] = CarbonImmutable::parse($this->asOf, config('crm.business_timezone'))->utc()->format('Y-m-d\TH:i:s.u\Z');
        }

        return [...app(InventoryFilters::class)->stock($filters), 'search' => trim($this->search)];
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>|null
     */
    private function details(User $actor, array $filters): ?array
    {
        $filters = [...$filters, 'site_id' => $this->detailSiteId, 'product_id' => $this->detailProductId];
        unset($filters['search']);
        $query = app(InventoryQuery::class);
        $group = $query->productBalancesForSites($actor, [$this->detailSiteId], $filters, PageParameters::fromArray(['per_page' => 1]));
        if ($group['total'] === 0) {
            return null;
        }
        $lotsPage = PageParameters::fromArray(['page' => $this->getPage('lotsPage'), 'per_page' => 10]);
        $historyPage = PageParameters::fromArray(['page' => $this->getPage('historyPage'), 'per_page' => 10]);
        $lots = $query->balancesForSites($actor, [$this->detailSiteId], $filters, $lotsPage);
        $history = $query->movementsForSites($actor, [$this->detailSiteId], $filters, $historyPage);

        return [
            'stock' => $group['data'][0],
            'lots' => new LengthAwarePaginator($lots['data'], $lots['total'], $lotsPage->perPage, $lotsPage->page),
            'history' => new LengthAwarePaginator($history['data'], $history['total'], $historyPage->perPage, $historyPage->page),
        ];
    }
}
