<?php

namespace App\Livewire\ReturnFinancialResolutions;

use App\Livewire\FiltersSites;
use App\Modules\Payments\Refunds\Queries\RefundQuery;
use Illuminate\Contracts\View\View;
use Illuminate\Pagination\LengthAwarePaginator;
use Livewire\Component;

class Index extends Component
{
    use FiltersSites;

    public string $status = '';

    public string $sourceKind = '';

    public function updated(string $property): void
    {
        if (in_array($property, ['status', 'sourceKind'], true)) {
            $this->resetPage();
        }
    }

    public function render(): View
    {
        $sites = $this->sitesWith(['payments.view']);
        $page = app(RefundQuery::class)->resolutions(auth()->user(), [
            'status' => $this->status === '' ? null : $this->status, 'source_kind' => $this->sourceKind === '' ? null : $this->sourceKind,
            'page' => $this->getPage(), 'per_page' => 20], $this->filteredSiteIds($sites));

        return view('livewire.return-financial-resolutions.index', ['sites' => $sites,
            'rows' => new LengthAwarePaginator($page['data'], $page['meta']['total'], 20, $this->getPage(), ['path' => request()->url()])])->layout('layouts::app');
    }
}
