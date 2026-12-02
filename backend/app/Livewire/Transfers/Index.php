<?php

namespace App\Livewire\Transfers;

use App\Modules\Identity\Access;
use App\Modules\Transfers\Queries\TransferQuery;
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

    protected bool $discrepancies = false;

    public string $direction = 'ALL';

    public string $status = '';

    public string $type = '';

    public string $search = '';

    public string $fromAt = '';

    public string $toAt = '';

    public function updated(string $property): void
    {
        if (in_array($property, ['direction', 'status', 'type', 'search', 'fromAt', 'toAt'], true)) {
            $this->resetPage();
        }
    }

    public function render(): View
    {
        $actor = auth()->user();
        $access = app(Access::class);
        $sites = $access->sites($actor, false);
        abort_unless($sites->contains(fn ($site): bool => $access->allows($actor, 'transfers.view', $site->id)), 403);
        $site = $sites->firstWhere('id', session('crm.site_id'));
        $page = PageParameters::fromArray(['page' => $this->getPage(), 'per_page' => 20]);
        $result = ['data' => [], 'total' => 0];
        $filterError = '';
        if ($site !== null) {
            $access->authorize($actor, 'transfers.view', $site->id);
            try {
                $input = ['site_id' => $site->id, 'search' => $this->search];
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
                $filters = $query->filters($input, $this->discrepancies);
                $result = $this->discrepancies ? $query->discrepancies($actor, $filters, $page) : $query->listing($actor, $filters, $page);
            } catch (ValidationException $exception) {
                $filterError = $exception->validator->errors()->first();
            }
        }

        return view('livewire.transfers.index', ['discrepancies' => $this->discrepancies, 'selectedSite' => $site, 'filterError' => $filterError,
            'canCreate' => $site && $site->is_active && $access->allows($actor, 'transfers.create', $site->id) && $access->allows($actor, 'stock.view', $site->id),
            'records' => new LengthAwarePaginator($result['data'], $result['total'], $page->perPage, $page->page, ['path' => request()->url()])])->layout('layouts::app');
    }
}
