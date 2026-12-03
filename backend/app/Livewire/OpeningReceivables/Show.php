<?php

namespace App\Livewire\OpeningReceivables;

use App\Modules\Receivables\Queries\CustomerAccountQuery;
use App\Support\Http\PageParameters;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\WithPagination;

class Show extends Component
{
    use WithPagination;

    #[Locked]
    public string $accountId;

    public function mount(string $account): void
    {
        $this->accountId = $account;
    }

    public function render(): View
    {
        return view('livewire.opening-receivables.show', ['entry' => app(CustomerAccountQuery::class)->show(auth()->user(), $this->accountId,
            PageParameters::fromArray(['page' => $this->getPage(), 'per_page' => 20]))])->layout('layouts::app');
    }
}
