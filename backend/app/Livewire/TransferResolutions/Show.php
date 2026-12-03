<?php

namespace App\Livewire\TransferResolutions;

use App\Modules\Transfers\Queries\TransferReturnQuery;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Locked;
use Livewire\Component;

class Show extends Component
{
    #[Locked]
    public string $transferId;

    #[Locked]
    public string $resolutionId;

    public function mount(string $transfer, string $resolution): void
    {
        $this->transferId = $transfer;
        $this->resolutionId = $resolution;
        app(TransferReturnQuery::class)->show(auth()->user(), $transfer, $resolution);
    }

    public function render(): View
    {
        return view('livewire.transfer-resolutions.show', app(TransferReturnQuery::class)
            ->show(auth()->user(), $this->transferId, $this->resolutionId))->layout('layouts::app');
    }
}
