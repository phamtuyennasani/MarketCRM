<?php

declare(strict_types=1);

namespace App\Livewire\Cutovers;

use App\Livewire\FiltersSites;
use App\Modules\Payments\Cutover\Queries\CutoverQuery;
use App\Modules\Payments\PaymentRuntime;
use App\Support\Http\PageParameters;
use Illuminate\Contracts\View\View;
use Illuminate\Pagination\LengthAwarePaginator;
use Livewire\Component;

class Index extends Component
{
    use FiltersSites;

    public string $state = '';

    public function updatedState(): void
    {
        $this->resetPage();
    }

    public function render(): View
    {
        app(PaymentRuntime::class)->assertFull();
        $sites = $this->sitesWith(['payments.cutover.manage']);
        $query = app(CutoverQuery::class);
        $rows = $query->listing(auth()->user(), $query->filters(['state' => $this->state ?: null], siteRequired: false),
            PageParameters::fromArray(['page' => $this->getPage(), 'per_page' => 20]), $this->filteredSiteIds($sites));

        return view('livewire.cutovers.index', ['sites' => $sites,
            'records' => new LengthAwarePaginator($rows['data'], $rows['meta']['total'], 20, $this->getPage(), ['path' => request()->url()])])->layout('layouts::app');
    }
}
