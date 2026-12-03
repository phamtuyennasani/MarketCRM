<?php

namespace App\Livewire\OpeningReceivables;

use App\Livewire\FiltersSites;
use App\Modules\Receivables\Queries\CustomerAccountQuery;
use App\Support\Http\PageParameters;
use Illuminate\Contracts\View\View;
use Illuminate\Pagination\LengthAwarePaginator;
use Livewire\Component;

class Index extends Component
{
    use FiltersSites;

    public string $search = '';

    public string $status = '';

    public function updated(): void
    {
        $this->resetPage();
    }

    public function render(): View
    {
        $sites = $this->sitesWith(['payments.view']);
        $query = app(CustomerAccountQuery::class);
        $page = $query->listing(auth()->user(), $query->filters(['search' => $this->search, 'status' => $this->status ?: null], siteRequired: false),
            PageParameters::fromArray(['page' => $this->getPage(), 'per_page' => 20]), $this->filteredSiteIds($sites));

        return view('livewire.opening-receivables.index', ['rows' => new LengthAwarePaginator($page['data'], $page['total'], 20, $this->getPage(), ['path' => request()->url()]),
            'sites' => $sites])->layout('layouts::app');
    }
}
