<?php

namespace App\Livewire\Shifts;

use App\Models\Shift;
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
        $record = Shift::query()->with(['site', 'period', 'responsibleUser'])->findOrFail($this->shiftId);
        app(ShiftPolicy::class)->authorizeView(auth()->user(), $record);

        return view('livewire.shifts.show', ['entry' => ShiftResource::make($record, auth()->user())])->layout('layouts::app');
    }
}
