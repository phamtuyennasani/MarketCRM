<?php

declare(strict_types=1);

namespace App\Livewire\Reports;

use App\Modules\Inventory\Queries\LotCostQuery;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Locked;
use Livewire\Component;

class LotCostHistory extends Component
{
    #[Locked]
    public string $lotId;

    #[Locked]
    public string $siteId;

    public function mount(string $lot): void
    {
        $this->lotId = $lot;
        $this->siteId = request()->validate(['site_id' => ['nullable', 'uuid']])['site_id'] ?? session('crm.site_id') ?? '';
        abort_if($this->siteId === '', 422, 'Chọn điểm để xem giá nhập.');
    }

    public function render(): View
    {
        return view('livewire.reports.lot-cost-history', ['entry' => app(LotCostQuery::class)->show(auth()->user(), $this->lotId, $this->siteId)])->layout('layouts::app');
    }
}
