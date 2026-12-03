<?php

namespace App\Livewire\RefundPayouts;

use App\Modules\Payments\Refunds\Queries\RefundQuery;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Locked;
use Livewire\Component;

class Show extends Component
{
    #[Locked]
    public string $intentId;

    public function mount(string $intent): void
    {
        $this->intentId = $intent;
    }

    public function render(): View
    {
        $entry = app(RefundQuery::class)->intentForCrm(auth()->user(), $this->intentId);

        return view('livewire.refund-payouts.show', ['entry' => $entry,
            'actors' => app(ActorLabels::class)->resolve([$entry['cashier_id'], $entry['created_by'], $entry['finalized_by'],
                $entry['cancelled_by'], $entry['payout']['cashier_id'] ?? null])])->layout('layouts::app');
    }
}
