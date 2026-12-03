<?php

declare(strict_types=1);

namespace App\Livewire\CashHandovers;

use App\Livewire\Cash\ActorLabels;
use App\Modules\Payments\CashClose\Queries\CashCloseQuery;
use Illuminate\Contracts\View\View;
use Illuminate\Pagination\LengthAwarePaginator;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\WithPagination;

class Show extends Component
{
    use WithPagination;

    #[Locked]
    public string $handoverId;

    public function mount(string $handover): void
    {
        $this->handoverId = $handover;
    }

    public function render(): View
    {
        $entry = app(CashCloseQuery::class)->handover(auth()->user(), $this->handoverId, ['page' => $this->getPage(), 'per_page' => 20]);
        $ids = [$entry['created_by'], $entry['sent_by']];
        foreach ($entry['lines'] as $line) {
            array_push($ids, $line['giver_id'], $line['recipient_id'], $line['custody_holder_id']);
        }
        foreach ($entry['receipts'] as $receipt) {
            array_push($ids, $receipt['confirmed_by'], $receipt['receiver_id']);
        }
        foreach ($entry['resolutions'] as $resolution) {
            array_push($ids, $resolution['actor_id'], $resolution['responsible_user_id']);
        }

        return view('livewire.cash-handovers.show', ['entry' => $entry, 'actors' => app(ActorLabels::class)->resolve($ids),
            'history' => new LengthAwarePaginator([], $entry['history_meta']['total'], 20, $this->getPage(), ['path' => request()->url()])])->layout('layouts::app');
    }
}
