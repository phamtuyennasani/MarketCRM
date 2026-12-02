<?php

namespace App\Livewire\Purchasing\Plans;

use App\Modules\Identity\Access;
use App\Modules\Purchasing\PurchasingAccess;
use App\Modules\Purchasing\Queries\PurchasePlanQuery;
use App\Support\Http\PageParameters;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\View\View;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Validation\ValidationException;
use Livewire\Component;
use Livewire\WithPagination;

class Index extends Component
{
    use WithPagination;

    public string $status = '';

    public string $search = '';

    public string $expectedFrom = '';

    public string $expectedTo = '';

    public function updated(string $property): void
    {
        if (in_array($property, ['status', 'search', 'expectedFrom', 'expectedTo'], true)) {
            $this->resetPage();
        }
    }

    public function render(): View
    {
        $actor = auth()->user();
        $access = app(Access::class);
        $sites = $access->sites($actor, false);
        if (! $sites->contains(fn ($site) => $access->allows($actor, 'purchase-plans.view', $site->id) || $access->allows($actor, 'goods-receipts.view', $site->id) || $access->allows($actor, 'goods-receipts.create', $site->id))) {
            throw new AuthorizationException;
        }
        $selected = session('crm.site_id');
        $site = is_string($selected) ? $sites->firstWhere('id', $selected) : null;
        $page = PageParameters::fromArray(['page' => $this->getPage(), 'per_page' => 20]);
        $result = ['data' => [], 'total' => 0];
        $filterError = '';
        if ($site) {
            app(PurchasingAccess::class)->planSite($actor, $site->id);
            try {
                $query = app(PurchasePlanQuery::class);
                $filters = $query->filters(['site_id' => $site->id, 'status' => $this->status ?: null, 'search' => $this->search, 'expected_from' => $this->expectedFrom ?: null, 'expected_to' => $this->expectedTo ?: null]);
                $result = $query->listing($actor, $filters, $page);
            } catch (ValidationException $exception) {
                $filterError = $exception->validator->errors()->first();
            }
        }
        $records = new LengthAwarePaginator($result['data'], $result['total'], $page->perPage, $page->page, ['path' => request()->url()]);

        return view('livewire.purchasing.plans.index', ['records' => $records, 'selectedSite' => $site, 'filterError' => $filterError,
            'canCreate' => $site && $site->is_active && $access->allows($actor, 'purchase-plans.manage', $site->id) && $access->allows($actor, 'suppliers.view', $site->id)])->layout('layouts::app');
    }
}
