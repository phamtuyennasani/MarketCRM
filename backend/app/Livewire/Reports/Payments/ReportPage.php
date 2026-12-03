<?php

declare(strict_types=1);

namespace App\Livewire\Reports\Payments;

use App\Models\Site;
use App\Modules\Reporting\Financial\Data\FinancialReportFilters;
use App\Modules\Reporting\Financial\Data\FinancialReportKinds;
use App\Modules\Reporting\Financial\Queries\FinancialReportQuery;
use App\Modules\Reporting\Financial\Services\FinancialReportExportService;
use App\Support\Commands\RequestResultLookup;
use App\Support\Errors\DomainError;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\View\View;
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

    public string $mode = 'EFFECTIVE';

    public string $rangeMode = 'ALL';

    public string $periodId = '';

    public string $fromPeriodId = '';

    public string $toPeriodId = '';

    public string $fromAt = '';

    public string $toAt = '';

    public string $asOf = '';

    public string $customerId = '';

    public string $sellerId = '';

    public string $collectorId = '';

    /** @var array<string,mixed> */
    #[Locked]
    public array $displayedFilters = [];

    #[Locked]
    public string $displayedFingerprint = '';

    /** @var array<string,mixed> */
    #[Locked]
    public array $exportInput = [];

    #[Locked]
    public string $exportKey = '';

    #[Locked]
    public ?string $exportId = null;

    #[Locked]
    public bool $exportUnknown = false;

    public string $notice = '';

    public function mount(string $kind): void
    {
        abort_unless(config('crm.schema_profile') === 'full' && isset(FinancialReportKinds::SLUGS[$kind]), 404);
        $this->kind = FinancialReportKinds::SLUGS[$kind];
        $sites = app(ReportOptions::class)->sites(auth()->user(), $this->kind);
        abort_if($sites->isEmpty(), 403);
        $values = app(FinancialReportFilters::class)->validate($this->kind, request()->query());
        $this->siteIds = $values['site_ids'] ?? array_values($sites->map(fn (Site $site): string => $site->id)->all());
        $this->mode = $values['mode'] ?? 'EFFECTIVE';
        foreach (['business_period_id' => 'periodId', 'from_period_id' => 'fromPeriodId', 'to_period_id' => 'toPeriodId',
            'customer_id' => 'customerId', 'seller_id' => 'sellerId', 'collector_id' => 'collectorId'] as $field => $property) {
            $this->{$property} = $values[$field] ?? '';
        }
        $this->rangeMode = isset($values['business_period_id']) ? 'ONE' : (isset($values['from_period_id']) ? 'RANGE' : (isset($values['from_at']) ? 'DATES' : 'ALL'));
        foreach (['as_of' => 'asOf', 'from_at' => 'fromAt', 'to_at' => 'toAt'] as $field => $property) {
            if (isset($values[$field])) {
                $this->{$property} = $this->local($values[$field]);
            }
        }
    }

    public function applyFilters(): void
    {
        $this->resetValidation();
        $this->resetPage();
        $this->exportId = null;
    }

    public function selectReportSite(string $siteId): void
    {
        $sites = app(ReportOptions::class)->sites(auth()->user(), $this->kind);
        abort_if($siteId !== '' && ! $sites->contains('id', $siteId), 403);
        $this->siteIds = $siteId === '' ? array_values($sites->map(fn (Site $site): string => $site->id)->all()) : [$siteId];
        $this->applyFilters();
    }

    public function refreshNow(): void
    {
        $this->asOf = '';
        $this->applyFilters();
    }

    public function prepareExport(): void
    {
        abort_if($this->exportInput !== [], 409, 'Giữ nguyên bản CSV đã chuẩn bị và mã yêu cầu cho tới khi biết kết quả.');
        abort_if($this->displayedFingerprint === '', 422, 'Xem báo cáo hợp lệ trước khi chuẩn bị CSV.');
        // Capture the screen already shown. The writer must compare this exact
        // fingerprint instead of silently recapturing newer values for export.
        $this->exportInput = [...$this->displayedFilters, 'expected_source_fingerprint' => $this->displayedFingerprint];
        $this->exportKey = (string) Str::uuid();
        $this->exportUnknown = false;
        $this->exportId = null;
        $this->notice = 'Đã giữ bộ lọc, mốc dữ liệu và phiên nguồn của màn hình vừa xem. CSV sẽ chứa toàn bộ các trang trong phạm vi này.';
    }

    public function exportCsv(): void
    {
        abort_if($this->exportInput === [], 422, 'Chuẩn bị bản CSV từ báo cáo trước khi xác nhận.');
        $this->resetValidation();
        $this->exportUnknown = true;
        try {
            $record = app(FinancialReportExportService::class)->create(auth()->user(), $this->kind, $this->exportKey, $this->exportInput);
            $this->exportId = $record['export_id'];
            $this->exportInput = [];
            $this->exportUnknown = false;
            $this->notice = 'Đã lưu CSV đúng phiên nguồn đã xác nhận. Quyền hiện tại được kiểm tra lại khi tải.';
            $this->dispatch('financial-export-resolved');
        } catch (AuthorizationException $error) {
            throw $error;
        } catch (ValidationException $error) {
            $this->setErrorBag($error->validator->errors());
            $this->exportInput = [];
            $this->exportUnknown = false;
            $this->dispatch('financial-export-resolved');
        } catch (DomainError $error) {
            $this->notice = $error->getMessage();
            if (in_array($error->errorCode, ['FINANCIAL_REPORT_STALE', 'FINANCIAL_REPORT_LIMIT',
                'FINANCIAL_REPORT_LIMIT_EXCEEDED', 'FINANCIAL_REPORT_EXPORT_LIMIT', 'FINANCIAL_REPORT_EXPORT_INVALID_DATA'], true)) {
                $this->exportInput = [];
                $this->exportUnknown = false;
                $this->dispatch('financial-export-resolved');
            }
        } catch (Throwable $error) {
            report($error);
            $this->notice = 'Chưa rõ kết quả lưu CSV. Giữ nguyên yêu cầu và thử lại bằng cùng mã; không chuẩn bị bản khác.';
        }
    }

    public function lookupExport(): void
    {
        abort_if($this->exportInput === [], 422, 'Chưa có yêu cầu xuất CSV cần tra lại.');
        $this->exportUnknown = true;
        try {
            $record = app(RequestResultLookup::class)->handle(auth()->user(), [
                'operation' => FinancialReportExportService::OPERATION, 'request_key' => $this->exportKey,
                'site_id' => $this->exportInput['site_ids'][0],
            ]);
            $this->exportId = $record['export_id'];
            $this->exportInput = [];
            $this->exportUnknown = false;
            $this->notice = 'Đã tìm thấy bản CSV của đúng mã yêu cầu. Không tạo thêm bản xuất.';
            $this->dispatch('financial-export-resolved');
        } catch (DomainError $error) {
            $this->notice = $error->getMessage();
        }
    }

    /** @return array<string,mixed> */
    private function input(): array
    {
        Validator::make(['site_ids' => $this->siteIds, 'range_mode' => $this->rangeMode], [
            'site_ids' => ['required', 'array', 'list', 'min:1', 'max:100'],
            'range_mode' => ['required', 'in:ALL,ONE,RANGE,DATES'],
        ])->validate();
        $input = ['site_ids' => $this->siteIds, 'mode' => $this->mode, 'page' => $this->getPage(), 'per_page' => 25];
        foreach (['customer_id' => $this->customerId, 'seller_id' => $this->sellerId, 'collector_id' => $this->collectorId] as $field => $value) {
            if ($value !== '') {
                $input[$field] = $value;
            }
        }
        if ($this->rangeMode === 'ONE') {
            Validator::make(['business_period_id' => $this->periodId], ['business_period_id' => ['required', 'uuid']])->validate();
            $input['business_period_id'] = $this->periodId;
        } elseif ($this->rangeMode === 'RANGE') {
            Validator::make(['from_period_id' => $this->fromPeriodId, 'to_period_id' => $this->toPeriodId], [
                'from_period_id' => ['required', 'uuid'], 'to_period_id' => ['required', 'uuid'],
            ])->validate();
            $input['from_period_id'] = $this->fromPeriodId;
            $input['to_period_id'] = $this->toPeriodId;
        }
        $times = ['as_of' => $this->asOf];
        if ($this->rangeMode === 'DATES') {
            $times += ['from_at' => $this->fromAt, 'to_at' => $this->toAt];
        }
        foreach ($times as $field => $value) {
            if ($value === '') {
                if ($field !== 'as_of') {
                    throw ValidationException::withMessages([$field => 'Chọn đủ hai đầu của khoảng ngày giờ.']);
                }

                continue;
            }
            Validator::make([$field => $value], [$field => ['required', 'date_format:Y-m-d\TH:i,Y-m-d\TH:i:s,Y-m-d\TH:i:s.v,Y-m-d\TH:i:s.u']])->validate();
            $input[$field] = CarbonImmutable::parse($value, config('crm.business_timezone'))->utc()->format('Y-m-d\TH:i:s.u\Z');
        }

        return $input;
    }

    private function local(string $value): string
    {
        return CarbonImmutable::parse($value)->setTimezone(config('crm.business_timezone'))->format('Y-m-d\TH:i:s.u');
    }

    public function render(): View
    {
        $options = app(ReportOptions::class);
        abort_if($options->sites(auth()->user(), $this->kind)->isEmpty(), 403);
        $report = null;
        try {
            $report = app(FinancialReportQuery::class)->read(auth()->user(), $this->kind, $this->input());
            $this->displayedFilters = app(FinancialReportFilters::class)->requestValues($report['filters']);
            $this->displayedFingerprint = $report['source_fingerprint'];
            if ($this->asOf === '') {
                $this->asOf = $this->local($report['as_of']);
            }
        } catch (ValidationException $error) {
            $this->setErrorBag($error->validator->errors());
        } catch (DomainError $error) {
            $this->addError('report', $error->getMessage());
        }

        return view('livewire.reports.payments.report-page', [
            'report' => $report, 'title' => FinancialReportKinds::LABELS[$this->kind],
            ...$options->choices(auth()->user(), $this->kind, $this->siteIds),
        ])->layout('layouts::app');
    }
}
