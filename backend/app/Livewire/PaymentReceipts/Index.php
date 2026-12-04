<?php

namespace App\Livewire\PaymentReceipts;

use App\Livewire\FiltersSites;
use App\Modules\Identity\Access;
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
        $commandSite = $this->siteId === '' ? null : $sites->firstWhere('id', $this->siteId);
        $canReceive = ($commandSite === null ? $sites : $sites->where('id', $commandSite->id))->contains(fn ($site): bool => $site->is_active
            && app(Access::class)->allows(auth()->user(), 'payments.receive', $site->id)
            && app(Access::class)->allows(auth()->user(), 'customers.view', $site->id));

        return view('livewire.payment-receipts.index', ['sites' => $sites,
            'rows' => new LengthAwarePaginator($page['data'], $page['meta']['total'], 20, $this->getPage(), ['path' => request()->url()]),
            'commandSite' => $commandSite, 'canReceive' => $canReceive])->layout('layouts::app');
    }
}
