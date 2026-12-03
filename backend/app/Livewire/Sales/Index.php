<?php

namespace App\Livewire\Sales;

use App\Models\Site;
use App\Modules\Identity\Access;
use App\Modules\Sales\Queries\SaleQuery;
use App\Support\Http\PageParameters;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

class Index extends Component
{
    use WithPagination;

    #[Url(as: 'site_id', except: '')]
    public string $filterSiteId = '';

    public string $search = '';

    public string $saleKind = '';

    public string $fromAt = '';

    public string $toAt = '';

    public function updated(string $property): void
    {
        if (in_array($property, ['filterSiteId', 'search', 'saleKind', 'fromAt', 'toAt'], true)) {
            $this->resetPage();
        }
    }

    public function render(): View
    {
        $actor = auth()->user();
        $access = app(Access::class);
        $sites = $access->siteAccess($actor, activeOnly: false)->sitesWith(['sales.view']);
        abort_if($sites->isEmpty(), 403);
        $site = $this->filterSiteId !== '' ? $sites->firstWhere('id', $this->filterSiteId) : null;
        abort_if($this->filterSiteId !== '' && $site === null, 403);
        $commandSite = $sites->firstWhere('id', session('crm.site_id'));
        $page = PageParameters::fromArray(['page' => $this->getPage(), 'per_page' => 20]);
        $result = ['data' => [], 'total' => 0];
        $filterError = '';
        try {
            $input = ['search' => $this->search, 'sale_kind' => $this->saleKind ?: null];
            if ($site !== null) {
                $input['site_id'] = $site->id;
            }
            foreach (['fromAt' => 'from_at', 'toAt' => 'to_at'] as $property => $field) {
                if ($this->{$property} !== '') {
                    Validator::make([$field => $this->{$property}], [$field => ['date_format:Y-m-d\TH:i,Y-m-d\TH:i:s']], [$field.'.date_format' => 'Ngày giờ tra cứu không hợp lệ.'])->validate();
                    $input[$field] = CarbonImmutable::parse($this->{$property}, config('crm.business_timezone'))->utc()->format('Y-m-d\TH:i:s.u\Z');
                }
            }
            $query = app(SaleQuery::class);
            $result = $query->listing($actor, $query->filters($input, allowAllSites: true), $page, array_values($sites->map(fn (Site $site): string => $site->id)->all()));
        } catch (ValidationException $exception) {
            $filterError = $exception->validator->errors()->first();
        }

        $records = new LengthAwarePaginator($result['data'], $result['total'], $page->perPage, $page->page, ['path' => request()->url()]);

        return view('livewire.sales.index', ['records' => $records, 'selectedSite' => $site, 'sites' => $sites, 'filterError' => $filterError,
            'canCreate' => $commandSite && $commandSite->is_active && $access->allows($actor, 'sales.create', $commandSite->id)])->layout('layouts::app');
    }
}
