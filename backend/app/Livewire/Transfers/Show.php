<?php

namespace App\Livewire\Transfers;

use App\Modules\Transfers\Queries\TransferQuery;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Locked;
use Livewire\Component;

class Show extends Component
{
    #[Locked]
    public string $transferId;

    public function mount(string $transfer): void
    {
        $this->transferId = $transfer;
        app(TransferQuery::class)->show(auth()->user(), $transfer);
    }

    public function render(): View
    {
        return view('livewire.transfers.show', ['entry' => app(TransferQuery::class)->show(auth()->user(), $this->transferId)])->layout('layouts::app');
    }
}
