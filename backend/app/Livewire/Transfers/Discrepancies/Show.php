<?php

namespace App\Livewire\Transfers\Discrepancies;

use App\Modules\Transfers\Queries\TransferQuery;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Locked;
use Livewire\Component;

class Show extends Component
{
    #[Locked]
    public string $discrepancyId;

    public function mount(string $discrepancy): void
    {
        $this->discrepancyId = $discrepancy;
        app(TransferQuery::class)->discrepancy(auth()->user(), $discrepancy);
    }

    public function render(): View
    {
        return view('livewire.transfers.discrepancy', ['entry' => app(TransferQuery::class)->discrepancy(auth()->user(), $this->discrepancyId)])->layout('layouts::app');
    }
}
