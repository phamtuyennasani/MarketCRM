<?php

namespace App\Livewire\Sales\Corrections;

use App\Modules\Identity\Access;
use App\Modules\Sales\Queries\SaleDocumentQuery;
use App\Support\Http\PageParameters;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Livewire\Component;
use Livewire\WithPagination;

abstract class DocumentIndex extends Component
{
    use WithPagination;

    protected string $kind = 'return';

    public string $search = '';

    public string $type = '';

    public string $fromAt = '';

    public string $toAt = '';

    public function updated(string $property): void
    {
        if (in_array($property, ['search', 'type', 'fromAt', 'toAt'], true)) {
            $this->resetPage();
        }
    }

    public function render(): View
    {
        $actor = auth()->user();
        $access = app(Access::class);
        $sites = $access->sites($actor, false);
        abort_unless($sites->contains(fn ($site) => $access->allows($actor, 'sales.view', $site->id)), 403);
        $site = $sites->firstWhere('id', session('crm.site_id'));
        $page = PageParameters::fromArray(['page' => $this->getPage(), 'per_page' => 20]);
        $result = ['data' => [], 'total' => 0];
        $filterError = '';
        if ($site) {
            $access->authorize($actor, 'sales.view', $site->id);
            try {
                $input = ['site_id' => $site->id, 'search' => $this->search];
                if ($this->kind === 'correction' && $this->type !== '') {
                    $input['type'] = $this->type;
                }
                foreach (['fromAt' => 'from_at', 'toAt' => 'to_at'] as $property => $field) {
                    if ($this->{$property} !== '') {
                        Validator::make([$field => $this->{$property}], [$field => ['date_format:Y-m-d\TH:i,Y-m-d\TH:i:s']], [$field.'.date_format' => 'Ngày giờ tra cứu không hợp lệ.'])->validate();
                        $input[$field] = CarbonImmutable::parse($this->{$property}, config('crm.business_timezone'))->utc()->format('Y-m-d\TH:i:s.u\Z');
                    }
                }
                $query = app(SaleDocumentQuery::class);
                $result = $query->listing($actor, $this->kind, $query->filters($input, $this->kind === 'correction'), $page);
            } catch (ValidationException $exception) {
                $filterError = $exception->validator->errors()->first();
            }
        }

        return view('livewire.sales.corrections.index', ['kind' => $this->kind, 'selectedSite' => $site, 'filterError' => $filterError,
            'records' => new LengthAwarePaginator($result['data'], $result['total'], $page->perPage, $page->page, ['path' => request()->url()])])->layout('layouts::app');
    }
}
