<?php

namespace App\Livewire\Inventory\Counts;

use App\Livewire\Inventory\Concerns\FiltersReadSites;
use App\Livewire\Inventory\Concerns\HandlesStockCommand;
use App\Models\Shift;
use App\Models\Site;
use App\Modules\Identity\Access;
use App\Modules\Inventory\Actions\BeginStockCount;
use App\Modules\Inventory\Queries\StockCountQuery;
use App\Modules\Inventory\StockCountAccess;
use App\Support\Http\FormSiteSelection;
use App\Support\Http\PageParameters;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\WithPagination;

class Index extends Component
{
    use FiltersReadSites;
    use HandlesStockCommand { resolveStockCommand as private resolveStockState; }
    use WithPagination;

    public string $search = '';

    public string $status = '';

    public string $beginSiteId = '';

    public function mount(): void
    {
        $this->beginSiteId = FormSiteSelection::resolve($this->countSites(), '');
    }

    /** @return Collection<int, Site> */
    private function countSites(): Collection
    {
        return FormSiteSelection::sites(auth()->user(), ['stock.view', 'shifts.view', 'inventory.count']);
    }

    #[Locked]
    public string $siteId = '';

    #[Locked]
    public bool $beginPrepared = false;

    public function updated(string $property): void
    {
        if ($property === 'beginSiteId') {
            $this->guardStockEditing();
            abort_if($this->beginPrepared, 409, 'Hủy bước xác nhận trước khi chọn sạp khác.');
        }
        if (in_array($property, ['search', 'status'], true)) {
            $this->resetPage();
        }
    }

    public function prepareBegin(): void
    {
        $this->guardStockEditing();
        $site = $this->validate(['beginSiteId' => ['required', 'uuid']])['beginSiteId'];
        abort_unless($this->countSites()->contains('id', $site), 403);
        app(StockCountAccess::class)->site(auth()->user(), $site);
        app(Access::class)->authorize(auth()->user(), 'inventory.count', $site);
        $shift = Shift::query()->where('site_id', $site)->where('status', 'OPEN')->first();
        if ($shift === null) {
            throw ValidationException::withMessages(['beginSiteId' => 'Sạp chưa có ca đang mở để kiểm kê.']);
        }
        $this->siteId = $site;
        $this->commandOperation = 'inventory.stock-count.begin';
        $this->lastInput = ['site_id' => $site, 'expected_shift_id' => $shift->id, 'version' => $shift->version];
        $this->requestKey = (string) Str::uuid();
        $this->beginPrepared = true;
        $this->failure = '';
    }

    public function begin(): void
    {
        abort_unless($this->beginPrepared, 422, 'Cần kiểm tra ca trước khi bắt đầu.');
        abort_if($this->lastInput === [], 422, 'Đọc lại ca trước khi xác nhận bắt đầu kiểm kê.');
        $this->runStockCommand('inventory.stock-count.begin', $this->stockCommandInput(), fn (array $input): array => app(BeginStockCount::class)->handle(auth()->user(), $this->requestKey, $input));
    }

    public function cancelBegin(): void
    {
        $this->guardStockEditing();
        $this->beginPrepared = false;
        $this->lastInput = [];
    }

    /** @return array<string, mixed> */
    protected function stockCommandInput(): array
    {
        return $this->lastInput;
    }

    /** @param array<string, mixed> $result */
    protected function acceptStockResult(array $result): void
    {
        $this->redirectRoute('crm.stock-counts.show', ['count' => $result['document_id']], navigate: true);
    }

    protected function resolveStockCommand(): void
    {
        $this->resolveStockState();
        $this->beginPrepared = false;
    }

    public function render(): View
    {
        $actor = auth()->user();
        $access = app(Access::class)->siteAccess($actor, false);
        $sites = $access->sitesWith(['stock.view', 'shifts.view']);
        abort_if($sites->isEmpty(), 403);
        $readSites = $this->filteredReadSites($sites);
        $countSites = $this->countSites();
        $page = PageParameters::fromArray(['page' => $this->getPage(), 'per_page' => 20]);
        $query = app(StockCountQuery::class);
        $result = $query->listingForSites($actor, array_values($readSites->modelKeys()), $query->filters(['site_id' => $readSites->first()->id, 'search' => $this->search, 'status' => $this->status ?: null]), $page);

        return view('livewire.inventory.counts.index', ['sites' => $sites, 'countSites' => $countSites,
            'records' => new LengthAwarePaginator($result['data'], $result['total'], $page->perPage, $page->page, ['path' => request()->url()]),
            'canBegin' => $countSites->isNotEmpty()])->layout('layouts::app');
    }
}
