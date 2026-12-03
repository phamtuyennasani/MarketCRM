<?php

declare(strict_types=1);

namespace App\Livewire\Reports;

use App\Livewire\FiltersSites;
use App\Models\Site;
use App\Models\Supplier;
use App\Modules\Identity\Access;
use App\Modules\Inventory\Actions\PostLotCostVersion;
use App\Modules\Inventory\Data\LotCostData;
use App\Modules\Inventory\Queries\LotCostQuery;
use App\Support\Commands\RequestResultLookup;
use App\Support\Errors\DomainError;
use App\Support\Errors\RequestInProgress;
use App\Support\Http\PageParameters;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Throwable;

class LotCosts extends Component
{
    use FiltersSites;

    public string $search = '';

    public string $status = 'PENDING';

    public bool $overdue = false;

    public string $supplierId = '';

    public string $fromDate = '';

    public string $toDate = '';

    /** @var array<string, array{unit_cost?: string, reason?: string}> */
    public array $prices = [];

    /** @var array<string, array<string, mixed>> */
    #[Locked]
    public array $intents = [];

    /** @var array<string, string> */
    #[Locked]
    public array $outcomes = [];

    /** @var array<string, int> */
    #[Locked]
    public array $versions = [];

    public function updatingSiteId(): void
    {
        abort_if($this->intents !== [], 409, 'Hoàn tất các dòng giá đã kiểm tra trước khi đổi bộ lọc sạp.');
    }

    public function updatedSiteId(): void
    {
        $this->reset('prices', 'versions', 'outcomes');
        $this->resetPage();
    }

    public function updated(string $property): void
    {
        if (in_array($property, ['search', 'status', 'overdue', 'supplierId', 'fromDate', 'toDate'], true)) {
            $this->resetPage();
        }
    }

    public function reviewPrices(): void
    {
        abort_if($this->intents !== [], 409, 'Cần xác nhận hoặc thử lại các dòng đã kiểm tra trước khi sửa.');
        $siteIds = $this->filteredSiteIds($this->costSites());
        $siteId = session('crm.site_id');
        abort_unless(is_string($siteId) && $siteIds === [$siteId], 422, 'Lọc đúng sạp thao tác trước khi kiểm tra giá nhập.');
        $this->outcomes = [];
        foreach ($this->read($siteIds)['data'] as $row) {
            $id = $row['id'];
            $draft = $this->prices[$id] ?? ['unit_cost' => '', 'reason' => ''];
            if (($draft['unit_cost'] ?? '') === '') {
                continue;
            }
            if (! $row['can_manage']) {
                $this->outcomes[$id] = 'Bạn không còn quyền nhập giá tại điểm này.';

                continue;
            }
            if ($row['version'] !== $this->versions[$id]) {
                $this->outcomes[$id] = 'Lô đã thay đổi. Đọc lại phiên bản rồi kiểm tra giá trước khi gửi.';

                continue;
            }
            try {
                $input = LotCostData::command(['site_id' => $siteId, 'version' => $this->versions[$id], 'unit_cost' => $draft['unit_cost'], 'reason' => $draft['reason'] ?? '']);
                $this->intents[$id] = ['request_key' => (string) Str::uuid(), 'lot_code' => $row['lot_code'], 'input' => $input];
            } catch (ValidationException $e) {
                $this->outcomes[$id] = implode(' ', array_merge(...array_values($e->errors())));
            }
        }
    }

    public function savePrices(): void
    {
        abort_if($this->intents === [], 422, 'Kiểm tra các dòng để giữ mã yêu cầu trước khi xác nhận lưu.');
        foreach ($this->intents as $id => $intent) {
            $siteId = $intent['input']['site_id'];
            try {
                if (session('crm.site_id') !== $siteId) {
                    app(RequestResultLookup::class)->handle(auth()->user(), ['operation' => PostLotCostVersion::OPERATION,
                        'request_key' => $intent['request_key'], 'site_id' => $siteId]);
                } else {
                    app(PostLotCostVersion::class)->handle(auth()->user(), $id, $intent['request_key'], $intent['input']);
                }
                $this->outcomes[$id] = 'Đã lưu giá. Yêu cầu tính giá vốn đã được ghi nhận.';
                unset($this->prices[$id], $this->intents[$id], $this->versions[$id]);
            } catch (ValidationException $e) {
                $this->outcomes[$id] = implode(' ', array_merge(...array_values($e->errors())));
                unset($this->intents[$id]);
            } catch (AuthorizationException $e) {
                $this->outcomes[$id] = $e->getMessage();
                unset($this->intents[$id]);
            } catch (DomainError $e) {
                $this->outcomes[$id] = $e->getMessage();
                if ($e->httpStatus < 500 && ! $e instanceof RequestInProgress && $e->errorCode !== 'REQUEST_RESULT_NOT_FOUND') {
                    unset($this->intents[$id]);
                }
                if ($e->errorCode === 'REQUEST_RESULT_NOT_FOUND' && session('crm.site_id') !== $siteId) {
                    $this->outcomes[$id] = 'Điểm làm việc đã đổi. Chưa có kết quả xác định; chọn lại đúng điểm rồi thử lại yêu cầu đã giữ.';
                }
            } catch (Throwable $e) {
                report($e);
                $this->outcomes[$id] = 'Chưa rõ kết quả. Bấm lưu lại để tra hoặc thử lại đúng yêu cầu đã gửi.';
            }
        }
    }

    public function refreshVersions(): void
    {
        abort_if($this->intents !== [], 409, 'Thử lại các yêu cầu chưa rõ kết quả trước khi đọc phiên bản mới.');
        foreach ($this->read($this->filteredSiteIds($this->costSites()))['data'] as $row) {
            $this->versions[$row['id']] = $row['version'];
        }
        $this->outcomes = [];
    }

    /** @param list<string> $siteIds
     * @return array{data: list<array<string, mixed>>, total: int}
     */
    private function read(array $siteIds): array
    {
        $query = app(LotCostQuery::class);

        return $query->listing(auth()->user(), $query->filters(['search' => $this->search,
            'status' => $this->status, 'overdue' => $this->overdue, 'supplier_id' => $this->supplierId ?: null,
            'from_date' => $this->fromDate ?: null, 'to_date' => $this->toDate ?: null], siteRequired: false),
            PageParameters::fromArray(['page' => $this->getPage(), 'per_page' => 20]), $siteIds);
    }

    /** @return Collection<int, Site> */
    private function costSites(): Collection
    {
        $scope = app(Access::class)->siteAccess(auth()->user(), activeOnly: false);

        return $scope->sites->filter(fn (Site $site): bool => $scope->allows('costs.view', $site->id) || $scope->allows('costs.manage', $site->id));
    }

    public function render(): View
    {
        $sites = $this->costSites();
        $siteIds = $this->filteredSiteIds($sites);
        try {
            $page = $this->read($siteIds);
        } catch (ValidationException $e) {
            $this->setErrorBag($e->validator->errors());
            $page = ['data' => [], 'total' => 0];
        }
        foreach ($page['data'] as $row) {
            $this->versions[$row['id']] ??= $row['version'];
        }
        $rows = new LengthAwarePaginator($page['data'], $page['total'], 20, $this->getPage(), ['path' => request()->url()]);

        return view('livewire.reports.lot-costs', ['rows' => $rows,
            'sites' => $sites, 'site' => count($siteIds) === 1 ? $sites->find($siteIds[0]) : null,
            'contextMatches' => $siteIds === [session('crm.site_id')],
            'suppliers' => app(Access::class)->allows(auth()->user(), 'suppliers.view', $siteIds[0]) ? Supplier::query()->orderBy('name')->get(['id', 'name']) : collect(),
        ])->layout('layouts::app');
    }
}
