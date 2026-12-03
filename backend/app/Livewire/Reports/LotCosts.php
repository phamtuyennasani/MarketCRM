<?php

declare(strict_types=1);

namespace App\Livewire\Reports;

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
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\WithPagination;
use Throwable;

class LotCosts extends Component
{
    use WithPagination;

    #[Locked]
    public string $siteId;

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

    public function mount(): void
    {
        $this->siteId = request()->validate(['site_id' => ['nullable', 'uuid']])['site_id'] ?? session('crm.site_id') ?? '';
        abort_if($this->siteId === '', 422, 'Chọn điểm làm việc để nhập giá.');
        $this->authorizeSite();
    }

    private function authorizeSite(): void
    {
        $access = app(Access::class);
        if (! $access->allows(auth()->user(), 'costs.view', $this->siteId) && ! $access->allows(auth()->user(), 'costs.manage', $this->siteId)) {
            throw new AuthorizationException('Bạn không còn quyền giá nhập tại điểm này.');
        }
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
        abort_unless(session('crm.site_id') === $this->siteId, 422, 'Điểm làm việc đã thay đổi. Quay về đúng điểm trước khi kiểm tra.');
        $this->outcomes = [];
        foreach ($this->read()['data'] as $row) {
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
                $input = LotCostData::command(['site_id' => $this->siteId, 'version' => $this->versions[$id], 'unit_cost' => $draft['unit_cost'], 'reason' => $draft['reason'] ?? '']);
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
            try {
                if (session('crm.site_id') !== $this->siteId) {
                    app(RequestResultLookup::class)->handle(auth()->user(), ['operation' => PostLotCostVersion::OPERATION,
                        'request_key' => $intent['request_key'], 'site_id' => $this->siteId]);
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
                if ($e->errorCode === 'REQUEST_RESULT_NOT_FOUND' && session('crm.site_id') !== $this->siteId) {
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
        foreach ($this->read()['data'] as $row) {
            $this->versions[$row['id']] = $row['version'];
        }
        $this->outcomes = [];
    }

    /** @return array{data: list<array<string, mixed>>, total: int} */
    private function read(): array
    {
        $query = app(LotCostQuery::class);

        return $query->listing(auth()->user(), $query->filters(['site_id' => $this->siteId, 'search' => $this->search,
            'status' => $this->status, 'overdue' => $this->overdue, 'supplier_id' => $this->supplierId ?: null,
            'from_date' => $this->fromDate ?: null, 'to_date' => $this->toDate ?: null]), PageParameters::fromArray(['page' => $this->getPage(), 'per_page' => 20]));
    }

    public function render(): View
    {
        $this->authorizeSite();
        try {
            $page = $this->read();
        } catch (ValidationException $e) {
            $this->setErrorBag($e->validator->errors());
            $page = ['data' => [], 'total' => 0];
        }
        foreach ($page['data'] as $row) {
            $this->versions[$row['id']] ??= $row['version'];
        }
        $rows = new LengthAwarePaginator($page['data'], $page['total'], 20, $this->getPage(), ['path' => request()->url()]);

        return view('livewire.reports.lot-costs', ['rows' => $rows,
            'site' => Site::query()->whereKey($this->siteId)->firstOrFail(),
            'contextMatches' => session('crm.site_id') === $this->siteId,
            'suppliers' => app(Access::class)->allows(auth()->user(), 'suppliers.view', $this->siteId) ? Supplier::query()->orderBy('name')->get(['id', 'name']) : collect(),
        ])->layout('layouts::app');
    }
}
