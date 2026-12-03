<?php

namespace App\Livewire\RefundObligations;

use App\Livewire\FiltersSites;
use App\Modules\Payments\Refunds\Queries\RefundQuery;
use Illuminate\Contracts\View\View;
use Illuminate\Pagination\LengthAwarePaginator;
use Livewire\Component;

class Index extends Component
{
    use FiltersSites;

    public string $status = '';

    public string $sourceType = '';

    public function updated(string $property): void
    {
        if (in_array($property, ['status', 'sourceType'], true)) {
            $this->resetPage();
        }
    }

    public function render(): View
    {
        $sites = $this->sitesWith(['payments.view']);
        $page = app(RefundQuery::class)->obligations(auth()->user(), [
            'status' => $this->status === '' ? null : $this->status, 'source_type' => $this->sourceType === '' ? null : $this->sourceType,
            'page' => $this->getPage(), 'per_page' => 20], $this->filteredSiteIds($sites));

        return view('livewire.refund-obligations.index', ['sites' => $sites,
            'rows' => new LengthAwarePaginator($page['data'], $page['meta']['total'], 20, $this->getPage(), ['path' => request()->url()])])->layout('layouts::app');
    }
}
