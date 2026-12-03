<?php

namespace App\Livewire\CashSessions;

use App\Livewire\FiltersSites;
use App\Modules\Cash\Queries\CashQuery;
use Illuminate\Contracts\View\View;
use Illuminate\Pagination\LengthAwarePaginator;
use Livewire\Component;

class Index extends Component
{
    use FiltersSites;

    public function render(): View
    {
        $sites = $this->sitesWith(['cash.view']);
        $page = app(CashQuery::class)->sessions(auth()->user(), ['page' => $this->getPage(), 'per_page' => 20], $this->filteredSiteIds($sites));

        return view('livewire.cash-sessions.index', ['sites' => $sites, 'rows' => new LengthAwarePaginator($page['data'], $page['meta']['total'], 20, $this->getPage(), ['path' => request()->url()])])->layout('layouts::app');
    }
}
