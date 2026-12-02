<?php

namespace App\Livewire\Sales;

use App\Modules\Sales\Queries\SaleQuery;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Locked;
use Livewire\Component;

class Show extends Component
{
    #[Locked]
    public string $saleId;

    public function mount(string $sale): void
    {
        $this->saleId = $sale;
        app(SaleQuery::class)->show(auth()->user(), $sale);
    }

    public function render(): View
    {
        return view('livewire.sales.show', ['entry' => app(SaleQuery::class)->show(auth()->user(), $this->saleId)])->layout('layouts::app');
    }
}
