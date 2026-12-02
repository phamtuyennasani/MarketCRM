<?php

namespace App\Livewire\Sales;

use App\Modules\Identity\Access;
use App\Modules\Sales\Queries\SaleQuery;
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

    public string $search = '';

    public string $saleKind = '';

    public string $fromAt = '';

    public string $toAt = '';

    public function updated(string $property): void
    {
        if (in_array($property, ['search', 'saleKind', 'fromAt', 'toAt'], true)) {
            $this->resetPage();
        }
    }

    public function render(): View
    {
        $actor = auth()->user();
        $access = app(Access::class);
        $sites = $access->sites($actor, false);
        abort_unless($sites->contains(fn ($site) => $access->allows($actor, 'sales.view', $site->id)), 403);
        $selected = session('crm.site_id');
        $site = is_string($selected) ? $sites->firstWhere('id', $selected) : null;
        $page = PageParameters::fromArray(['page' => $this->getPage(), 'per_page' => 20]);
        $result = ['data' => [], 'total' => 0];
        $filterError = '';
        if ($site) {
            $access->authorize($actor, 'sales.view', $site->id);
            try {
                $input = ['site_id' => $site->id, 'search' => $this->search, 'sale_kind' => $this->saleKind ?: null];
                foreach (['fromAt' => 'from_at', 'toAt' => 'to_at'] as $property => $field) {
                    if ($this->{$property} !== '') {
                        Validator::make([$field => $this->{$property}], [$field => ['date_format:Y-m-d\TH:i,Y-m-d\TH:i:s']], [$field.'.date_format' => 'Ngày giờ tra cứu không hợp lệ.'])->validate();
                        $input[$field] = CarbonImmutable::parse($this->{$property}, config('crm.business_timezone'))->utc()->format('Y-m-d\TH:i:s.u\Z');
                    }
                }
                $query = app(SaleQuery::class);
                $result = $query->listing($actor, $query->filters($input), $page);
            } catch (ValidationException $exception) {
                $filterError = $exception->validator->errors()->first();
            }
        }
        $records = new LengthAwarePaginator($result['data'], $result['total'], $page->perPage, $page->page, ['path' => request()->url()]);

        return view('livewire.sales.index', ['records' => $records, 'selectedSite' => $site, 'filterError' => $filterError,
            'canCreate' => $site && $site->is_active && $access->allows($actor, 'sales.create', $site->id)])->layout('layouts::app');
    }
}
