<?php

namespace App\Livewire\Context;

use App\Models\BusinessPeriod;
use App\Models\Shift;
use App\Modules\Identity\Access;
use Illuminate\Contracts\View\View;
use Livewire\Component;

class OperatingContext extends Component
{
    public function render(): View
    {
        $actor = auth()->user();
        $access = app(Access::class);
        $siteId = session('crm.site_id');
        $canView = is_string($siteId) && $access->allows($actor, 'shifts.view', $siteId);
        $shift = $canView ? Shift::query()->with('period')->where('site_id', $siteId)->whereIn('status', ['OPEN', 'COUNTING'])->first() : null;
        // A site still operating in CLOSING keeps its own period after the market activates the next one.
        $period = $shift?->period;
        if ($period === null && ($canView || $access->allows($actor, 'periods.manage'))) {
            $period = BusinessPeriod::query()->where('status', 'ACTIVE')->first();
        }

        return view('livewire.context.operating-context', ['period' => $period, 'shift' => $shift]);
    }
}
