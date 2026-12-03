<?php

namespace App\Livewire\TransferResolutions\Compensations;

use App\Modules\Transfers\Queries\TransferCompensationQuery;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Locked;
use Livewire\Component;

class Show extends Component
{
    #[Locked]
    public string $transferId;

    #[Locked]
    public string $compensationId;

    public function mount(string $transfer, string $compensation): void
    {
        $this->transferId = $transfer;
        $this->compensationId = $compensation;
        app(TransferCompensationQuery::class)->show(auth()->user(), $transfer, $compensation);
    }

    public function render(): View
    {
        return view('livewire.transfer-resolutions.compensations.show', app(TransferCompensationQuery::class)
            ->show(auth()->user(), $this->transferId, $this->compensationId))->layout('layouts::app');
    }
}
