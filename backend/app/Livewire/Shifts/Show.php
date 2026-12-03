<?php

namespace App\Livewire\Shifts;

use App\Models\Shift;
use App\Models\ShiftCloseSnapshot;
use App\Modules\Identity\Access;
use App\Modules\Shifts\ShiftPolicy;
use App\Modules\Shifts\ShiftResource;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Locked;
use Livewire\Component;

class Show extends Component
{
    #[Locked]
    public string $shiftId;

    public function mount(string $shift): void
    {
        $record = Shift::query()->findOrFail($shift);
        app(ShiftPolicy::class)->authorizeView(auth()->user(), $record);
        $this->shiftId = $record->id;
    }

    public function render(): View
    {
        $record = Shift::query()->with(['site', 'period', 'responsibleUser'])
            ->select('shifts.*')->addSelect(['close_report_id' => ShiftCloseSnapshot::query()
            ->select('id')->whereColumn('shift_id', 'shifts.id')->limit(1)])
            ->findOrFail($this->shiftId);
        app(ShiftPolicy::class)->authorizeView(auth()->user(), $record);

        $canViewCloseReport = $record->status === 'CLOSED' && $record->getAttribute('close_report_id') !== null
            && app(Access::class)->allows(auth()->user(), 'stock.view', $record->site_id);

        return view('livewire.shifts.show', ['entry' => ShiftResource::make($record, auth()->user()),
            'canViewCloseReport' => $canViewCloseReport])->layout('layouts::app');
    }
}
