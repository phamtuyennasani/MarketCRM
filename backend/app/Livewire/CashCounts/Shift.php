<?php

declare(strict_types=1);

namespace App\Livewire\CashCounts;

use App\Modules\Payments\CashClose\Queries\CashCloseQuery;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Locked;
use Livewire\Component;

class Shift extends Component
{
    #[Locked]
    public string $shiftId;

    public function mount(string $shift): void
    {
        $this->shiftId = $shift;
        $entry = app(CashCloseQuery::class)->shift(auth()->user(), $shift);
        if ($entry['cash_count'] !== null) {
            $this->redirectRoute('crm.cash-counts.show', ['count' => $entry['cash_count']['id']], navigate: true);
        }
    }

    public function render(): View
    {
        return view('livewire.cash-counts.shift', ['entry' => app(CashCloseQuery::class)->shift(auth()->user(), $this->shiftId)])->layout('layouts::app');
    }
}
