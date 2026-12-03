<?php

namespace App\Livewire\CashSessions;

use App\Modules\Cash\Queries\CashQuery;
use Illuminate\Contracts\View\View;
use Illuminate\Pagination\LengthAwarePaginator;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\WithPagination;

class Index extends Component
{
    use WithPagination;

    #[Locked]
    public string $siteId = '';

    public function mount(): void
    {
        $this->siteId = request()->validate(['site_id' => ['nullable', 'uuid']])['site_id'] ?? session('crm.site_id') ?? '';
    }

    public function render(): View
    {
        $page = app(CashQuery::class)->sessions(auth()->user(), ['site_id' => $this->siteId, 'page' => $this->getPage(), 'per_page' => 20]);

        return view('livewire.cash-sessions.index', ['rows' => new LengthAwarePaginator($page['data'], $page['meta']['total'], 20, $this->getPage(), ['path' => request()->url()])])->layout('layouts::app');
    }
}
