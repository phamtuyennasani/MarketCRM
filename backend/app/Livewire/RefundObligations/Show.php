<?php

namespace App\Livewire\RefundObligations;

use App\Livewire\RefundPayouts\ActorLabels;
use App\Modules\Payments\Refunds\Queries\RefundQuery;
use Illuminate\Contracts\View\View;
use Illuminate\Pagination\LengthAwarePaginator;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\WithPagination;

class Show extends Component
{
    use WithPagination;

    #[Locked]
    public string $obligationId;

    public function mount(string $obligation): void
    {
        $this->obligationId = $obligation;
    }

    public function render(): View
    {
        $entry = app(RefundQuery::class)->obligation(auth()->user(), $this->obligationId, ['page' => $this->getPage(), 'per_page' => 20]);
        $total = max($entry['intents_meta']['total'], $entry['payouts_meta']['total']);
        $actorIds = [$entry['source']['approved_by']];
        foreach ($entry['intents'] as $intent) {
            $actorIds[] = $intent['cashier_id'];
            $actorIds[] = $intent['finalized_by'];
        }
        foreach ($entry['payouts'] as $payout) {
            $actorIds[] = $payout['cashier_id'];
        }

        return view('livewire.refund-obligations.show', ['entry' => $entry,
            'actors' => app(ActorLabels::class)->resolve($actorIds),
            'history' => new LengthAwarePaginator([], $total, 20, $this->getPage(), ['path' => request()->url()])])->layout('layouts::app');
    }
}
