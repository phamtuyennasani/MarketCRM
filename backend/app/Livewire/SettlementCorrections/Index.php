<?php

namespace App\Livewire\SettlementCorrections;

use App\Livewire\FiltersSites;
use App\Modules\Payments\Corrections\Queries\SettlementCorrectionQuery;
use Illuminate\Contracts\View\View;
use Illuminate\Pagination\LengthAwarePaginator;
use Livewire\Component;

class Index extends Component
{
    use FiltersSites;

    public string $status = '';

    public string $kind = '';

    public function updated(string $property): void
    {
        if (in_array($property, ['status', 'kind'], true)) {
            $this->resetPage();
        }
    }

    public function render(): View
    {
        $sites = $this->sitesWith(['payments.view']);
        $page = app(SettlementCorrectionQuery::class)->listing(auth()->user(), [
            'status' => $this->status === '' ? null : $this->status, 'kind' => $this->kind === '' ? null : $this->kind,
            'page' => $this->getPage(), 'per_page' => 20], $this->filteredSiteIds($sites));

        return view('livewire.settlement-corrections.index', ['sites' => $sites,
            'rows' => new LengthAwarePaginator($page['data'], $page['meta']['total'], 20, $this->getPage(), ['path' => request()->url()])])->layout('layouts::app');
    }
}
