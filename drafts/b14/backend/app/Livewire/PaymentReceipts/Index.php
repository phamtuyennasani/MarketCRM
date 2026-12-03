<?php

namespace App\Livewire\PaymentReceipts;

use App\Models\Site;
use App\Modules\Identity\Access;
use App\Modules\Payments\Queries\PaymentReceiptQuery;
use Illuminate\Contracts\View\View;
use Illuminate\Pagination\LengthAwarePaginator;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\WithPagination;

class Index extends Component
{
    use WithPagination;

    #[Locked]
    public string $siteId = '';

    public string $kind = '';

    public function mount(): void
    {
        $this->siteId = request()->validate(['site_id' => ['nullable', 'uuid']])['site_id'] ?? session('crm.site_id') ?? '';
        abort_if($this->siteId === '', 422, 'Chọn điểm để xem phiếu thu.');
    }

    public function updatedKind(): void
    {
        $this->resetPage();
    }

    public function render(): View
    {
        $page = app(PaymentReceiptQuery::class)->listing(auth()->user(), ['site_id' => $this->siteId,
            'kind' => $this->kind === '' ? null : $this->kind, 'page' => $this->getPage(), 'per_page' => 20]);

        return view('livewire.payment-receipts.index', ['site' => Site::query()->findOrFail($this->siteId),
            'rows' => new LengthAwarePaginator($page['data'], $page['meta']['total'], 20, $this->getPage(), ['path' => request()->url()]),
            'canReceive' => app(Access::class)->allows(auth()->user(), 'payments.receive', $this->siteId)])->layout('layouts::app');
    }
}
