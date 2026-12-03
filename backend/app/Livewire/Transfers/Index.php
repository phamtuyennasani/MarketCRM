<?php

namespace App\Livewire\Transfers;

use App\Models\Site;
use App\Modules\Identity\Access;
use App\Modules\Transfers\Queries\TransferQuery;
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

    protected bool $discrepancies = false;

    public string $direction = 'ALL';

    public string $status = '';

    public string $type = '';

    public string $search = '';

    public string $fromAt = '';

    public string $toAt = '';

    public function updated(string $property): void
    {
        if (in_array($property, ['filterSiteId', 'direction', 'status', 'type', 'search', 'fromAt', 'toAt'], true)) {
            $this->resetPage();
        }
    }

    public function render(): View
    {
        $actor = auth()->user();
        $access = app(Access::class);
        $sites = $access->siteAccess($actor, activeOnly: false)->sitesWith(['transfers.view']);
        abort_if($sites->isEmpty(), 403);
        $site = $this->filterSiteId !== '' ? $sites->firstWhere('id', $this->filterSiteId) : null;
        abort_if($this->filterSiteId !== '' && $site === null, 403);
        $commandSite = $sites->firstWhere('id', session('crm.site_id'));
        $page = PageParameters::fromArray(['page' => $this->getPage(), 'per_page' => 20]);
        $result = ['data' => [], 'total' => 0];
        $filterError = '';
        try {
            $input = ['search' => $this->search];
            if ($site !== null) {
                $input['site_id'] = $site->id;
            }
            foreach (['status', ...($this->discrepancies ? ['type'] : ['direction'])] as $field) {
                if ($this->{$field} !== '') {
                    $input[$field] = $this->{$field};
                }
            }
            foreach (['fromAt' => 'from_at', 'toAt' => 'to_at'] as $property => $field) {
                if ($this->{$property} !== '') {
                    Validator::make([$field => $this->{$property}], [$field => ['date_format:Y-m-d\TH:i,Y-m-d\TH:i:s']], [$field.'.date_format' => 'Ngày giờ tra cứu không hợp lệ.'])->validate();
                    $input[$field] = CarbonImmutable::parse($this->{$property}, config('crm.business_timezone'))->utc()->format('Y-m-d\TH:i:s.u\Z');
                }
            }
            $query = app(TransferQuery::class);
            $filters = $query->filters($input, $this->discrepancies, allowAllSites: true);
            $result = $this->discrepancies ? $query->discrepancies($actor, $filters, $page, array_values($sites->map(fn (Site $site): string => $site->id)->all())) : $query->listing($actor, $filters, $page, array_values($sites->map(fn (Site $site): string => $site->id)->all()));
        } catch (ValidationException $exception) {
            $filterError = $exception->validator->errors()->first();
        }

        return view('livewire.transfers.index', ['discrepancies' => $this->discrepancies, 'selectedSite' => $site, 'sites' => $sites, 'filterError' => $filterError,
            'canCreate' => $commandSite && $commandSite->is_active && $access->allows($actor, 'transfers.create', $commandSite->id) && $access->allows($actor, 'stock.view', $commandSite->id),
            'records' => new LengthAwarePaginator($result['data'], $result['total'], $page->perPage, $page->page, ['path' => request()->url()])])->layout('layouts::app');
    }
}
