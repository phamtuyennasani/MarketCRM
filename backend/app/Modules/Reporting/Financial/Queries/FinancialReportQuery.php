<?php

declare(strict_types=1);

namespace App\Modules\Reporting\Financial\Queries;

use App\Models\User;
use App\Modules\Inventory\Queries\ReadSnapshot;
use App\Modules\Reporting\Financial\Data\FinancialReportFilters;
use App\Modules\Reporting\Financial\FinancialReportAccess;
use App\Modules\Reporting\Financial\Services\CashReportData;
use App\Modules\Reporting\Financial\Services\FinancialReportPresenter;
use App\Modules\Reporting\Financial\Services\HandoverReportData;
use App\Modules\Reporting\Financial\Services\ReceiptReportData;
use App\Modules\Reporting\Financial\Services\ReceivableReportData;
use App\Modules\Reporting\Financial\Services\RefundReportData;
use App\Modules\Reporting\Financial\Services\RevenueReportData;
use App\Support\Clock\Clock;
use App\Support\Commands\CanonicalPayload;
use App\Support\Errors\DomainError;
use Illuminate\Database\Connection;
use Illuminate\Validation\ValidationException;

final class FinancialReportQuery
{
    public function __construct(private FinancialReportFilters $parser, private FinancialReportAccess $access,
        private ReadSnapshot $snapshots, private RevenueReportData $revenue, private ReceiptReportData $receipts,
        private ReceivableReportData $receivables, private RefundReportData $refunds, private CashReportData $cash,
        private HandoverReportData $handovers, private FinancialReportPresenter $presenter, private CanonicalPayload $canonical, private Clock $clock) {}

    /** @param array<string,mixed> $input
     * @return array<string,mixed>
     */
    public function read(User $actor, string $kind, array $input, bool $exportAll = false): array
    {
        $filters = $this->parser->parse($kind, $input);
        $scope = $this->access->scope($actor, $kind, $filters);
        $filters['site_ids'] = $scope['site_ids'];
        $result = $this->snapshots->run(function (Connection $db) use ($actor, $kind, $filters, $scope, $exportAll): array {
            $this->access->assertCurrent($actor, $scope);
            [$periodIds, $periods] = $this->periods($db, $filters);
            $facts = match ($kind) {
                'pay_revenue' => $this->revenue->capture($actor, $db, $filters, $periodIds),
                'pay_collections' => $this->receipts->capture($db, $filters, $periodIds),
                'pay_receivables' => $this->receivables->capture($db, $filters, $periodIds),
                'pay_refunds' => $this->refunds->capture($db, $filters, $periodIds),
                'pay_cash' => $this->cash->capture($db, $filters, $periodIds),
                'pay_handovers' => $this->handovers->capture($db, $filters, $periodIds),
                default => throw new \LogicException('Kind was validated before reading.'),
            };
            if (count($facts['rows']) > 20000) {
                throw new DomainError('FINANCIAL_REPORT_LIMIT', 'Báo cáo vượt giới hạn nguồn. Hãy chọn phạm vi hẹp hơn.', 422);
            }
            $rows = $this->presenter->rows($actor, $db, $facts['rows'], $scope);
            usort($rows, fn (array $a, array $b): int => [$a['site_id'] ?? '', $a['occurred_at'] ?? '', $a['row_type'], $a['source_id'] ?? $a['id'] ?? '']
                <=> [$b['site_id'] ?? '', $b['occurred_at'] ?? '', $b['row_type'], $b['source_id'] ?? $b['id'] ?? '']);
            $fingerprintFilters = $filters;
            unset($fingerprintFilters['page'], $fingerprintFilters['per_page']);
            $manifest = ['schema' => 1, 'kind' => $kind, 'filters' => $fingerprintFilters, 'facts' => $facts['manifest']];
            // The comparison includes the complete safe display, before paging.
            // data_as_of is capture metadata, not a reason to stale identical facts.
            $fingerprint = $this->canonical->hash(['sources' => $manifest, 'summary' => $facts['summary'], 'rows' => $rows, 'periods' => $periods]);
            $total = count($rows);
            $result = ['kind' => $kind, 'mode' => $filters['mode'], 'filters' => $filters, 'as_of' => $filters['as_of'],
                'data_as_of' => $this->clock->now()->format('Y-m-d\TH:i:s.u\Z'),
                'scope' => ['site_ids' => $scope['site_ids'], 'mode' => $scope['mode'], 'customer_details' => $scope['customer_details'], 'sale_details' => $scope['sale_details'], 'cash_details' => $scope['cash_details']],
                'summary' => $facts['summary'], 'rows' => $exportAll ? $rows : array_slice($rows, ($filters['page'] - 1) * $filters['per_page'], $filters['per_page']),
                'pagination' => ['page' => $filters['page'], 'per_page' => $filters['per_page'], 'total' => $total,
                    'last_page' => max(1, (int) ceil($total / $filters['per_page']))],
                'periods' => $periods, 'source_fingerprint' => $fingerprint];
            if ($exportAll) {
                $result['_source_manifest'] = [...$manifest, 'source_fingerprint' => $fingerprint];
            }

            return $result;
        });
        $this->access->assertCurrent($actor, $scope);

        return $result;
    }

    /** @param array<string,mixed> $filters
     * @return array{0:list<string>|null,1:list<array<string,mixed>>}
     */
    private function periods(Connection $db, array $filters): array
    {
        $query = $db->table('business_periods')->orderBy('start_date')->orderBy('id');
        if (isset($filters['business_period_id'])) {
            $query->where('id', $filters['business_period_id']);
        } elseif (isset($filters['from_period_id'])) {
            $from = $db->table('business_periods')->where('id', $filters['from_period_id'])->first();
            $to = $db->table('business_periods')->where('id', $filters['to_period_id'])->first();
            if (! $from || ! $to || $from->start_date > $to->start_date) {
                throw ValidationException::withMessages(['to_period_id' => 'Khoảng kỳ kinh doanh không hợp lệ.']);
            }
            $query->whereBetween('start_date', [$from->start_date, $to->start_date]);
        }
        $periods = $query->get(['id', 'code', 'label', 'start_date', 'end_date'])->map(fn ($row): array => [
            'id' => $row->id, 'code' => $row->code, 'label' => $row->label, 'start_date' => $row->start_date, 'end_date' => $row->end_date,
        ])->values()->all();
        if (isset($filters['business_period_id']) && $periods === []) {
            throw ValidationException::withMessages(['business_period_id' => 'Không tìm thấy kỳ báo cáo.']);
        }

        return [in_array($filters['period_mode'], ['ONE', 'RANGE'], true) ? array_column($periods, 'id') : null, array_values($periods)];
    }
}
