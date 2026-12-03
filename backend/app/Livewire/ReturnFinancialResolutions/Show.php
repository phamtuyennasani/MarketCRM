<?php

namespace App\Livewire\ReturnFinancialResolutions;

use App\Livewire\RefundPayouts\ActorLabels;
use App\Modules\Payments\Refunds\Queries\RefundQuery;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Locked;
use Livewire\Component;

class Show extends Component
{
    #[Locked]
    public string $resolutionId;

    public function mount(string $resolution): void
    {
        $this->resolutionId = $resolution;
    }

    public function render(): View
    {
        $entry = app(RefundQuery::class)->resolution(auth()->user(), $this->resolutionId);

        return view('livewire.return-financial-resolutions.show', ['entry' => $entry,
            'actors' => app(ActorLabels::class)->resolve([$entry['created_by'], $entry['approved_by']])])->layout('layouts::app');
    }
}
