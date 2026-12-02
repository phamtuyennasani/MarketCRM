<?php

namespace App\Livewire\Purchasing;

use App\Modules\Identity\Access;
use App\Modules\Purchasing\Queries\GoodsReceiptQuery;
use App\Support\Http\PageParameters;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\View\View;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Livewire\Component;
use Livewire\WithPagination;

class ReceiptsIndex extends Component
{
    use WithPagination;

    public string $search = '';

    public string $discrepancy = '';

    public string $fromAt = '';

    public string $toAt = '';

    public function updated(string $property): void
    {
        if (in_array($property, ['search', 'discrepancy', 'fromAt', 'toAt'], true)) {
            $this->resetPage();
        }
    }

    public function render(): View
    {
        $actor = auth()->user();
        $access = app(Access::class);
        $sites = $access->sites($actor, false);
        if (! $sites->contains(fn ($site) => $access->allows($actor, 'goods-receipts.view', $site->id))) {
            throw new AuthorizationException;
        }
        $selected = session('crm.site_id');
        $site = is_string($selected) ? $sites->firstWhere('id', $selected) : null;
        $page = PageParameters::fromArray(['page' => $this->getPage(), 'per_page' => 20]);
        $result = ['data' => [], 'total' => 0];
        $filterError = '';
        if ($site) {
            $access->authorize($actor, 'goods-receipts.view', $site->id);
            try {
                $input = ['site_id' => $site->id, 'search' => $this->search, 'has_discrepancy' => $this->discrepancy === '' ? null : $this->discrepancy];
                foreach (['fromAt' => 'from_at', 'toAt' => 'to_at'] as $property => $field) {
                    if ($this->{$property} !== '') {
                        Validator::make([$field => $this->{$property}], [$field => ['date_format:Y-m-d\TH:i,Y-m-d\TH:i:s']], [$field.'.date_format' => 'Ngày giờ tra cứu không hợp lệ.'])->validate();
                        $input[$field] = CarbonImmutable::parse($this->{$property}, config('crm.business_timezone'))->utc()->format('Y-m-d\TH:i:s.u\Z');
                    }
                }
                $query = app(GoodsReceiptQuery::class);
                $result = $query->listing($actor, $query->filters($input), $page);
            } catch (ValidationException $exception) {
                $filterError = $exception->validator->errors()->first();
            }
        }
        $records = new LengthAwarePaginator($result['data'], $result['total'], $page->perPage, $page->page, ['path' => request()->url()]);

        return view('livewire.purchasing.receipts-index', ['records' => $records, 'selectedSite' => $site, 'filterError' => $filterError])->layout('layouts::app');
    }
}
