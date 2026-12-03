<?php

namespace App\Livewire\OpeningReceivables;

use App\Models\Site;
use App\Modules\Receivables\Queries\CustomerAccountQuery;
use App\Support\Http\PageParameters;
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

    public string $search = '';

    public string $status = '';

    public function mount(): void
    {
        $this->siteId = request()->validate(['site_id' => ['nullable', 'uuid']])['site_id'] ?? session('crm.site_id') ?? '';
        abort_if($this->siteId === '', 422, 'Chọn điểm làm việc để xem công nợ.');
    }

    public function updated(): void
    {
        $this->resetPage();
    }

    public function render(): View
    {
        $query = app(CustomerAccountQuery::class);
        $page = $query->listing(auth()->user(), $query->filters(['site_id' => $this->siteId, 'search' => $this->search, 'status' => $this->status ?: null]),
            PageParameters::fromArray(['page' => $this->getPage(), 'per_page' => 20]));

        return view('livewire.opening-receivables.index', ['rows' => new LengthAwarePaginator($page['data'], $page['total'], 20, $this->getPage(), ['path' => request()->url()]),
            'site' => Site::query()->findOrFail($this->siteId)])->layout('layouts::app');
    }
}
