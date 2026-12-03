<?php

declare(strict_types=1);

namespace App\Livewire\CashFundMovements;

use App\Livewire\Cash\ActorLabels;
use App\Modules\Payments\CashClose\Queries\CashFundMovementQuery;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Locked;
use Livewire\Component;

class Show extends Component
{
    #[Locked]
    public string $movementId;

    public function mount(string $movement): void
    {
        $this->movementId = $movement;
    }

    public function render(): View
    {
        $entry = app(CashFundMovementQuery::class)->show(auth()->user(), $this->movementId);

        return view('livewire.cash-fund-movements.show', ['entry' => $entry,
            'actors' => app(ActorLabels::class)->resolve(array_values(array_intersect_key($entry,
                array_flip(['giver_id', 'recipient_id', 'created_by', 'confirmed_by', 'finalized_by', 'cancelled_by']))))])->layout('layouts::app');
    }
}
