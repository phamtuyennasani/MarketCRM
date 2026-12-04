<?php

namespace App\Livewire\PaymentReceipts;

use App\Livewire\FiltersSites;
use App\Modules\Payments\Queries\PaymentReceiptQuery;
use Illuminate\Contracts\View\View;
use Illuminate\Pagination\LengthAwarePaginator;
use Livewire\Component;

class Index extends Component
{
    use FiltersSites;

    public string $kind = '';

    public function updatedKind(): void
    {
        $this->resetPage();
    }

    public function render(): View
    {
        $sites = $this->sitesWith(['payments.view']);
        $page = app(PaymentReceiptQuery::class)->listing(auth()->user(), [
            'kind' => $this->kind === '' ? null : $this->kind, 'page' => $this->getPage(), 'per_page' => 20], $this->filteredSiteIds($sites));

        return view('livewire.payment-receipts.index', ['sites' => $sites,
            'rows' => new LengthAwarePaginator($page['data'], $page['meta']['total'], 20, $this->getPage(), ['path' => request()->url()]),
        ])->layout('layouts::app');
    }
}
