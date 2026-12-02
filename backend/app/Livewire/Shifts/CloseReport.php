<?php

namespace App\Livewire\Shifts;

use App\Modules\Inventory\Queries\CloseReportQuery;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Locked;
use Livewire\Component;

class CloseReport extends Component
{
    #[Locked]
    public string $shiftId;

    public function mount(string $shift): void
    {
        $this->shiftId = $shift;
        app(CloseReportQuery::class)->show(auth()->user(), $shift);
    }

    public function render(): View
    {
        return view('livewire.shifts.close-report', ['entry' => app(CloseReportQuery::class)->show(auth()->user(), $this->shiftId)])->layout('layouts::app');
    }
}
