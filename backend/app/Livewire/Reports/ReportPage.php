<?php

declare(strict_types=1);

namespace App\Livewire\Reports;

use App\Models\BusinessPeriod;
use App\Models\Customer;
use App\Models\Lot;
use App\Models\Product;
use App\Models\Site;
use App\Models\Supplier;
use App\Models\User;
use App\Modules\Identity\Access;
use App\Modules\Reporting\Queries\ReportQuery;
use App\Modules\Reporting\Resources\ReportLabels;
use App\Modules\Reporting\Services\ReportExportService;
use App\Support\Errors\DomainError;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\WithPagination;
use Throwable;

class ReportPage extends Component
{
    use WithPagination;

    #[Locked]
    public string $kind;

    /** @var list<string> */
    public array $siteIds = [];

    public string $periodId = '';

    public string $fromPeriodId = '';

    public string $toPeriodId = '';

    public string $productId = '';

    public string $lotId = '';

    public string $condition = '';

    public string $supplierId = '';

    public string $customerId = '';

    public string $sellerId = '';

    public string $asOf = '';

    public string $costAsOf = '';

    public string $fromAt = '';

    public bool $includeCosts = true;

    #[Locked]
    public string $exportKey = '';

    /** @var array<string, mixed> */
    #[Locked]
    public array $exportInput = [];

    #[Locked]
    public ?string $exportId = null;

    public string $notice = '';

    public function mount(string $kind = 'dashboard'): void
    {
        abort_unless(isset(ReportLabels::KINDS[$kind]), 404);
        $this->kind = $kind;
        $sites = $this->allowedSites();
        abort_if($sites->isEmpty(), 403);
        $context = session('crm.site_id');
        $this->siteIds = is_string($context) && $sites->contains('id', $context) ? [$context] : array_values($sites->map(fn (Site $site): string => $site->id)->all());
        if (in_array($kind, ['dashboard', 'sales', 'costs'], true)) {
            $this->periodId = $this->periods()->first()->id ?? '';
        }
    }

    public function applyFilters(): void
    {
        $this->resetPage();
        $this->resetValidation();
        $this->exportId = null;
        if ($this->exportInput === []) {
            $this->exportKey = '';
        }
    }

    public function prepareExport(): void
    {
        abort_if($this->exportInput !== [], 409, 'Cần xác nhận hoặc tra lại bản CSV đã chuẩn bị.');
        $this->resetValidation();
        try {
            $report = app(ReportQuery::class)->read(auth()->user(), $this->kind, $this->input());
            $this->exportInput = [...$this->input(), 'as_of' => $report['as_of'], 'cost_as_of' => $report['cost_as_of']];
            $this->exportKey = (string) Str::uuid();
            $this->exportId = null;
            $this->notice = 'Đã giữ bộ lọc, mốc dữ liệu và mã yêu cầu. Xác nhận để lưu toàn bộ kết quả vào CSV.';
        } catch (ValidationException $e) {
            $this->setErrorBag($e->validator->errors());
        }
    }

    public function exportCsv(): void
    {
        abort_if($this->exportInput === [], 422, 'Chuẩn bị bản CSV trước khi xác nhận để giữ đúng mã yêu cầu.');
        $this->resetValidation();
        try {
            $record = app(ReportExportService::class)->create(auth()->user(), $this->kind, $this->exportKey, $this->exportInput);
            $this->exportId = $record['export_id'];
            $this->exportInput = [];
            $this->notice = 'Đã lưu bản CSV cùng bộ lọc, mốc dữ liệu và phiên giá. Quyền được kiểm tra lại khi tải.';
        } catch (ValidationException $e) {
            $this->setErrorBag($e->validator->errors());
            $this->exportInput = [];
        } catch (DomainError $e) {
            $this->notice = $e->getMessage();
        } catch (Throwable $e) {
            report($e);
            $this->notice = 'Chưa rõ kết quả xuất. Bấm xuất lại để thử đúng yêu cầu đã giữ.';
        }
    }

    /** @return array<string, mixed> */
    private function input(): array
    {
        $input = ['site_ids' => $this->siteIds, 'include_costs' => $this->includeCosts, 'page' => $this->getPage(), 'per_page' => 20];
        foreach (['business_period_id' => $this->periodId, 'from_period_id' => $this->fromPeriodId, 'to_period_id' => $this->toPeriodId,
            'product_id' => $this->productId, 'lot_id' => $this->lotId, 'condition' => $this->condition,
            'supplier_id' => $this->supplierId, 'seller_id' => $this->sellerId, 'customer_id' => $this->customerId] as $field => $value) {
            if ($value !== '') {
                $input[$field] = $value;
            }
        }
        foreach (['as_of' => $this->asOf, 'cost_as_of' => $this->costAsOf, 'from_at' => $this->fromAt] as $field => $value) {
            if ($value !== '') {
                Validator::make([$field => $value], [$field => ['required', 'date_format:Y-m-d\\TH:i,Y-m-d\\TH:i:s']])->validate();
                $input[$field] = CarbonImmutable::parse($value, config('crm.business_timezone'))->utc()->format('Y-m-d\TH:i:s.u\Z');
            }
        }

        return $input;
    }

    /** @return Collection<int, Site> */
    private function allowedSites(): Collection
    {
        $access = app(Access::class);

        return $access->sites(auth()->user(), false)->filter(fn ($site) => collect($this->requirements($this->kind))->every(fn (string $permission) => $access->allows(auth()->user(), $permission, $site->id)));
    }

    /** @return list<string> */
    private function requirements(string $kind): array
    {
        return match ($kind) {
            'dashboard', 'sales' => ['reports.view', 'sales.view'],
            'stock', 'waste' => ['reports.view', 'stock.view'],
            'transfers' => ['reports.view', 'stock.view', 'transfers.view'],
            'costs' => ['reports.view', 'sales.view', 'stock.view', 'costs.view'],
            default => throw new \LogicException('Unsupported report page.'),
        };
    }

    /** @return Collection<int, BusinessPeriod> */
    private function periods(): Collection
    {
        return BusinessPeriod::query()->whereHas('participants', fn ($q) => $q->whereIn('site_id', $this->allowedSites()->pluck('id')))->orderByDesc('start_date')->orderBy('id')->get();
    }

    /**
     * @param  Collection<int, Site>  $sites
     * @return Collection<int, Lot>
     */
    private function availableLots(Collection $sites): Collection
    {
        $access = app(Access::class);
        $selected = $sites->whereIn('id', $this->siteIds);
        $stockSites = $selected->filter(fn (Site $site): bool => $access->allows(auth()->user(), 'stock.view', $site->id))->modelKeys();
        $salesSites = $selected->filter(fn (Site $site): bool => $access->allows(auth()->user(), 'sales.view', $site->id))->modelKeys();

        return Lot::query()->with('product:id,name')
            ->where(fn (Builder $query) => $query
                ->whereExists(fn (QueryBuilder $movements) => $movements->selectRaw('1')->from('stock_movements as m')
                    ->whereColumn('m.lot_id', 'lots.id')->whereIn('m.site_id', $stockSites))
                ->orWhereExists(fn (QueryBuilder $sales) => $sales->selectRaw('1')->from('sale_items as i')->join('sales as s', 's.id', '=', 'i.sale_id')
                    ->whereColumn('i.lot_id', 'lots.id')->whereIn('s.site_id', $salesSites)))
            ->when($this->productId !== '', fn (Builder $query) => $query->where('product_id', $this->productId))
            ->orderBy('lot_code')->orderBy('id')->get(['id', 'lot_code', 'product_id']);
    }

    public function render(): View
    {
        $sites = $this->allowedSites();
        abort_if($sites->isEmpty(), 403);
        $access = app(Access::class);
        $all = fn (string $permission): bool => $this->siteIds !== [] && collect($this->siteIds)->every(fn (string $id) => $access->allows(auth()->user(), $permission, $id));
        $lots = $this->availableLots($sites);
        if ($this->lotId !== '' && ! $lots->contains('id', $this->lotId)) {
            $this->lotId = '';
        }
        $showCondition = ! in_array($this->kind, ['sales', 'transfers'], true) && $all('stock.view');
        if (! $showCondition) {
            $this->condition = '';
        }
        $availableKinds = array_filter(ReportLabels::KINDS, fn (string $kind): bool => $access->sites(auth()->user(), false)->contains(fn ($site) => collect($this->requirements($kind))->every(fn (string $permission) => $access->allows(auth()->user(), $permission, $site->id))), ARRAY_FILTER_USE_KEY);
        $report = null;
        try {
            $report = app(ReportQuery::class)->read(auth()->user(), $this->kind, $this->input());
        } catch (ValidationException $e) {
            $this->setErrorBag($e->validator->errors());
        }
        $rows = new LengthAwarePaginator($report['rows'] ?? [], $report['pagination']['total'] ?? 0, 20, $this->getPage(), ['path' => request()->url()]);

        return view('livewire.reports.report-page', [
            'report' => $report, 'rows' => $rows, 'title' => ReportLabels::KINDS[$this->kind], 'kinds' => $availableKinds,
            'sites' => $sites, 'periods' => $this->periods(), 'products' => Product::query()->orderBy('name')->get(['id', 'name']),
            'lots' => $lots, 'showCondition' => $showCondition,
            'suppliers' => $all('suppliers.view') ? Supplier::query()->orderBy('name')->get(['id', 'name']) : collect(),
            'customers' => $all('customers.view') ? Customer::query()->orderBy('name')->get(['id', 'name']) : collect(),
            'sellers' => User::query()->whereHas('sites', fn ($q) => $q->whereIn('sites.id', $sites->pluck('id')))->orderBy('name')->get(['id', 'name']),
        ])->layout('layouts::app');
    }
}
