<?php

namespace App\Livewire\Purchasing\Plans;

use App\Models\Site;
use App\Modules\Identity\Access;
use App\Modules\Purchasing\Queries\PurchasePlanQuery;
use App\Support\Http\PageParameters;
use Illuminate\Contracts\View\View;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

class Index extends Component
{
    use WithPagination;

    #[Url(as: 'site_id', except: '')]
    public string $filterSiteId = '';

    public string $status = '';

    public string $search = '';

    public string $expectedFrom = '';

    public string $expectedTo = '';

    public function updated(string $property): void
    {
        if (in_array($property, ['filterSiteId', 'status', 'search', 'expectedFrom', 'expectedTo'], true)) {
            $this->resetPage();
        }
    }

    public function render(): View
    {
        $actor = auth()->user();
        $access = app(Access::class);
        $siteAccess = $access->siteAccess($actor, activeOnly: false);
        $sites = $siteAccess->sites->filter(fn ($site): bool => $siteAccess->allows('purchase-plans.view', $site->id)
            || $siteAccess->allows('goods-receipts.view', $site->id) || $siteAccess->allows('goods-receipts.create', $site->id));
        abort_if($sites->isEmpty(), 403);
        $site = $this->filterSiteId !== '' ? $sites->firstWhere('id', $this->filterSiteId) : null;
        abort_if($this->filterSiteId !== '' && $site === null, 403);
        $commandSite = $sites->firstWhere('id', session('crm.site_id'));
        $page = PageParameters::fromArray(['page' => $this->getPage(), 'per_page' => 20]);
        $result = ['data' => [], 'total' => 0];
        $filterError = '';
        try {
            $query = app(PurchasePlanQuery::class);
            $input = ['status' => $this->status ?: null, 'search' => $this->search, 'expected_from' => $this->expectedFrom ?: null, 'expected_to' => $this->expectedTo ?: null];
            if ($site !== null) {
                $input['site_id'] = $site->id;
            }
            $filters = $query->filters($input, allowAllSites: true);
            $result = $query->listing($actor, $filters, $page, array_values($sites->map(fn (Site $site): string => $site->id)->all()));
        } catch (ValidationException $exception) {
            $filterError = $exception->validator->errors()->first();
        }

        $records = new LengthAwarePaginator($result['data'], $result['total'], $page->perPage, $page->page, ['path' => request()->url()]);

        return view('livewire.purchasing.plans.index', ['records' => $records, 'selectedSite' => $site, 'sites' => $sites, 'filterError' => $filterError,
            'canCreate' => $commandSite && $commandSite->is_active && $access->allows($actor, 'purchase-plans.manage', $commandSite->id) && $access->allows($actor, 'suppliers.view', $commandSite->id)])->layout('layouts::app');
    }
}
