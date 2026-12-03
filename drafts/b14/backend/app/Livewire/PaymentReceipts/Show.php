<?php

namespace App\Livewire\PaymentReceipts;

use App\Modules\Payments\Queries\PaymentReceiptQuery;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Locked;
use Livewire\Component;

class Show extends Component
{
    #[Locked]
    public string $receiptId;

    public function mount(string $receipt): void
    {
        $this->receiptId = $receipt;
    }

    public function render(): View
    {
        return view('livewire.payment-receipts.show', ['entry' => app(PaymentReceiptQuery::class)
            ->show(auth()->user(), $this->receiptId)])->layout('layouts::app');
    }
}
