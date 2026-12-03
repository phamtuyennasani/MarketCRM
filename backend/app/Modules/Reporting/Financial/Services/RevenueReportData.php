<?php

declare(strict_types=1);

namespace App\Modules\Reporting\Financial\Services;

use App\Models\User;
use App\Modules\Reporting\Services\SalesReportData;
use App\Support\Errors\DomainError;
use Carbon\CarbonImmutable;
use Illuminate\Database\Connection;

final class RevenueReportData
{
    public function __construct(private SalesReportData $sales) {}

    /** @param array<string,mixed> $filters
     * @param  list<string>|null  $periodIds
     * @return array{summary:array<string,mixed>,rows:list<array<string,mixed>>,manifest:array<string,mixed>}
     */
    public function capture(User $actor, Connection $db, array $filters, ?array $periodIds): array
    {
        if ($db->transactionLevel() < 1) {
            throw new \LogicException('Financial report facts require the caller snapshot.');
        }
        // Each sale/return/price source uses its own posting time and period.
        // Filtering the underlying sources preserves order counts and returns
        // across windows; subtracting cumulative order counts would not.
        $committedAsOf = $filters['as_of'];
        if (isset($filters['from_at'])) {
            $end = min($filters['as_of'], CarbonImmutable::parse($filters['to_at'])->subMicrosecond()->format('Y-m-d\TH:i:s.u\Z'));
            $filters['as_of'] = $end;
        }
        $capture = $this->sales->capture($actor, $db, $filters, $periodIds, $filters['from_at'] ?? null, $committedAsOf);
        if (count($capture['manifest']) > 20000) {
            throw new DomainError('FINANCIAL_REPORT_LIMIT', 'Báo cáo có quá nhiều nguồn bán hàng. Hãy thu hẹp phạm vi.', 422);
        }
        foreach ($capture['rows'] as &$row) {
            $row['row_type'] = 'REVENUE';
            unset($row['_cogs']);
        }
        unset($row);

        return ['summary' => ['basis' => 'SALES_DOCUMENTS', ...$capture['summary']], 'rows' => $capture['rows'],
            'manifest' => ['sales_lines' => $capture['manifest']]];
    }
}
