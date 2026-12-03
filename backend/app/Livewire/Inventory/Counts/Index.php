<?php

namespace App\Livewire\Inventory\Counts;

use App\Livewire\Inventory\Concerns\FiltersReadSites;
use App\Livewire\Inventory\Concerns\HandlesStockCommand;
use App\Models\Shift;
use App\Modules\Identity\Access;
use App\Modules\Inventory\Actions\BeginStockCount;
use App\Modules\Inventory\Queries\StockCountQuery;
use App\Modules\Inventory\StockCountAccess;
use App\Support\Http\PageParameters;
use Illuminate\Contracts\View\View;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Str;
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

    #[Locked]
    public string $siteId = '';

    #[Locked]
    public bool $beginPrepared = false;

    public function updated(string $property): void
    {
        if (in_array($property, ['search', 'status'], true)) {
            $this->resetPage();
        }
    }

    public function prepareBegin(): void
    {
        $this->guardStockEditing();
        $site = session('crm.site_id');
        abort_unless(is_string($site), 422, 'Chọn điểm trước khi bắt đầu kiểm kê.');
        app(StockCountAccess::class)->site(auth()->user(), $site);
        app(Access::class)->authorize(auth()->user(), 'inventory.count', $site);
        $shift = Shift::query()->where('site_id', $site)->where('status', 'OPEN')->firstOrFail();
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
        $selected = session('crm.site_id');
        $operatingSite = is_string($selected) ? $sites->firstWhere('id', $selected) : null;
        $page = PageParameters::fromArray(['page' => $this->getPage(), 'per_page' => 20]);
        $query = app(StockCountQuery::class);
        $result = $query->listingForSites($actor, array_values($readSites->modelKeys()), $query->filters(['site_id' => $readSites->first()->id, 'search' => $this->search, 'status' => $this->status ?: null]), $page);

        return view('livewire.inventory.counts.index', ['sites' => $sites, 'operatingSite' => $operatingSite,
            'records' => new LengthAwarePaginator($result['data'], $result['total'], $page->perPage, $page->page, ['path' => request()->url()]),
            'canBegin' => $operatingSite && $operatingSite->is_active && $access->allows('inventory.count', $operatingSite->id) && Shift::query()->where('site_id', $operatingSite->id)->where('status', 'OPEN')->exists()])->layout('layouts::app');
    }
}
