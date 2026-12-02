<?php

namespace App\Livewire\Purchasing;

use App\Modules\Identity\Access;
use App\Modules\Purchasing\Queries\GoodsReceiptQuery;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Locked;
use Livewire\Component;

class ReceiptShow extends Component
{
    #[Locked]
    public string $receiptId;

    public function mount(string $receipt): void
    {
        $this->receiptId = $receipt;
        app(GoodsReceiptQuery::class)->show(auth()->user(), $receipt);
    }

    public function render(): View
    {
        $entry = app(GoodsReceiptQuery::class)->show(auth()->user(), $this->receiptId);

        return view('livewire.purchasing.receipt-show', ['entry' => $entry,
            'canViewStock' => app(Access::class)->allows(auth()->user(), 'stock.view', $entry['site_id'])])->layout('layouts::app');
    }
}
