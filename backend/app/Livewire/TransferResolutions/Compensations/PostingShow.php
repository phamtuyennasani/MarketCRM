<?php

namespace App\Livewire\TransferResolutions\Compensations;

use App\Modules\Transfers\Queries\TransferCompensationQuery;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Locked;
use Livewire\Component;

class PostingShow extends Component
{
    #[Locked]
    public string $transferId;

    #[Locked]
    public string $compensationId;

    #[Locked]
    public string $postingId;

    public function mount(string $transfer, string $compensation, string $posting): void
    {
        $this->transferId = $transfer;
        $this->compensationId = $compensation;
        $this->postingId = $posting;
        app(TransferCompensationQuery::class)->posting(auth()->user(), $transfer, $compensation, $posting);
    }

    public function render(): View
    {
        return view('livewire.transfer-resolutions.compensations.posting', app(TransferCompensationQuery::class)
            ->posting(auth()->user(), $this->transferId, $this->compensationId, $this->postingId))->layout('layouts::app');
    }
}
