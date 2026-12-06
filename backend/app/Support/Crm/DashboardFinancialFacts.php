<?php

declare(strict_types=1);

namespace App\Support\Crm;

use App\Models\SaleSettlementSnapshot;
use App\Modules\Payments\Refunds\Queries\RefundRows;
use App\Modules\Payments\Refunds\Services\ReturnFinancialState;
use App\Modules\Payments\Sources\PaymentSourceProof;
use App\Modules\Reporting\Financial\Services\FinancialReportWindow;
use App\Modules\Reporting\Financial\Services\ReceiptReportData;
use App\Modules\Reporting\Financial\Services\RefundReportData;
use App\Modules\Reporting\Financial\Services\ReportCommittedTime;
use App\Modules\Reporting\Services\ReportMath;
use App\Support\Errors\DomainError;
use Brick\Math\BigInteger;
use Carbon\CarbonImmutable;
use Illuminate\Database\Connection;
use Illuminate\Database\Query\Builder;

/** Financial legs remain separate: checkout cash, new credit, collection, and return offset. */
final readonly class DashboardFinancialFacts
{
    public function __construct(private PaymentSourceProof $proof, private ReceiptReportData $receipts,
        private RefundReportData $refunds, private ReturnFinancialState $returns, private RefundRows $rows) {}

    /** Caller owns mysql_report snapshot and payments.view at every selected site.
     * @param  array<string,mixed>  $filters
     * @param  list<string>  $periods
     * @return array<string,mixed>
     */
    public function capture(Connection $db, array $filters, array $periods, bool $includeCustomerNames = false): array
    {
        $filters['mode'] = 'EFFECTIVE';
        $window = new FinancialReportWindow($db, $filters, $periods);
        $checkout = $debt = '0';
        $purchases = 0;
        $bySite = $covered = $manifest = [];
        $sources = SaleSettlementSnapshot::on($db->getName())->whereIn('site_id', $filters['site_ids'])
            ->whereIn('business_period_id', $periods)->where('status', 'POSTED')
            ->where('posted_at', '<=', CarbonImmutable::parse($filters['as_of'])->utc()->format('Y-m-d H:i:s.u'))
            ->orderBy('id')->limit(20001)->get();
        FinancialReportWindow::limit($sources->count());
        foreach ($sources as $source) {
            if (! ReportCommittedTime::reached($db, $source->request_result_id, $source->posted_at->utc()->format('Y-m-d\TH:i:s.u\Z'), $filters['as_of'])) {
                continue;
            }
            $this->proof->settlement($source, 'POSTED');
            $covered[$source->sale_id] = true;
            $checkout = ReportMath::add($checkout, $source->paid_at_checkout, 0);
            $debt = ReportMath::add($debt, $source->debt_added_at_checkout, 0);
            $bySite[$source->site_id] = ReportMath::add($bySite[$source->site_id] ?? '0', $source->paid_at_checkout, 0);
            if (BigInteger::of($source->debt_added_at_checkout)->isPositive()) {
                $purchases++;
            }
            $manifest[] = $source->only(['id', 'sale_id', 'paid_at_checkout', 'debt_added_at_checkout', 'version', 'request_result_id']);
        }
        // Legacy STOCK_ONLY sales have no settlement. Their missing cash legs must not become zero.
        $coverage = true;
        $sales = $db->table('sales')->whereIn('site_id', $filters['site_ids'])->whereIn('business_period_id', $periods)
            ->where('status', 'POSTED')->where('posted_at', '<=', CarbonImmutable::parse($filters['as_of'])->utc()->format('Y-m-d H:i:s.u'))
            ->whereExists(fn (Builder $q) => $q->selectRaw('1')->from('request_results as c')
                ->whereColumn('c.result_reference', 'sales.id')->whereColumn('c.site_id', 'sales.site_id')
                ->where('c.operation', 'sales.post')->whereNotNull('c.result_payload')
                ->where('c.posted_at', '<=', CarbonImmutable::parse($filters['as_of'])->utc()->format('Y-m-d H:i:s.u')))
            ->orderBy('id')->limit(20001)->get(['id', 'site_id']);
        FinancialReportWindow::limit($sales->count());
        $siteCoverage = array_fill_keys($filters['site_ids'], true);
        foreach ($sales as $sale) {
            if (! isset($covered[$sale->id])) {
                $coverage = false;
                $siteCoverage[$sale->site_id] = false;
            }
        }
        $receipt = $this->receipts->capture($db, $filters, $periods, originPeriodOnly: true);
        $receiptCount = 0;
        foreach ($receipt['rows'] as $row) {
            if ($row['row_type'] === 'RECEIPT' && $row['available'] && BigInteger::of($row['debt_collection_amount'])->isPositive()) {
                $receiptCount++;
            }
        }
        $offset = '0';
        $headers = $this->rows->query($db->table('return_financial_resolutions')->whereIn('site_id', $filters['site_ids'])
            ->where('source_kind', 'RETURN')->whereIn('posting_period_id', $periods)->whereNotNull('posted_at')
            ->orderBy('id')->limit(20001));
        FinancialReportWindow::limit(count($headers));
        foreach ($headers as $header) {
            if (! $window->contains($header['posting_period_id'], $header['posted_at'])
                || ! ReportCommittedTime::reached($db, $header['approve_request_result_id'], $header['posted_at'], $filters['as_of'])) {
                continue;
            }
            $state = $this->returns->read($header['id'], $db->getName());
            $resolution = $state->body['resolution'];
            $offset = ReportMath::add($offset, $resolution['debt_cancel_amount'] ?? '0', 0);
            $manifest[] = ['id' => $header['id'], 'fingerprint' => $resolution['source_fingerprint'], 'debt_cancel_amount' => $resolution['debt_cancel_amount'] ?? '0'];
        }
        try {
            $refund = $this->refunds->capture($db, $filters, $periods);
            $unpaid = array_values(array_filter($refund['rows'], fn (array $row): bool => $row['row_type'] === 'OBLIGATION'
                && BigInteger::of($row['remaining_amount'])->isPositive()));
            usort($unpaid, fn (array $a, array $b): int => strcmp($a['occurred_at'], $b['occurred_at']) ?: strcmp($a['source_id'], $b['source_id']));
            $returnDecisions = array_values(array_unique(array_column(array_filter($unpaid,
                fn (array $row): bool => $row['source_type'] === 'RETURN'), 'decision_id')));
            $decisionKinds = $returnDecisions === [] ? [] : $db->table('return_financial_resolutions')
                ->whereIn('id', $returnDecisions)->whereIn('site_id', $filters['site_ids'])->pluck('source_kind', 'id')->all();
            $returnOnly = $unpaid !== [];
            foreach ($unpaid as $row) {
                if ($row['source_type'] !== 'RETURN' || ($decisionKinds[$row['decision_id']] ?? null) !== 'RETURN') {
                    $returnOnly = false;
                }
            }
            $preview = null;
            if ($unpaid !== []) {
                $first = $unpaid[0];
                // Window flow columns can be zero for an old obligation. These facts are its proven state at cutoff.
                $state = $refund['manifest'][$first['source_id']]['current'];
                $name = $includeCustomerNames && $first['customer_id'] !== null
                    ? $db->table('customers')->where('id', $first['customer_id'])->value('name') : null;
                $preview = ['source_type' => $first['source_type'], 'customer_name' => $name, 'customer_name_available' => $name !== null,
                    'obligation_amount' => $state['approved_amount'], 'paid_amount' => $state['paid_amount'], 'remaining_amount' => $state['remaining_amount']];
            }
            $outstanding = ['available' => true, 'amount' => $refund['summary']['remaining_amount'], 'count' => count($unpaid),
                'period_basis' => 'ALL_PERIODS', 'preview' => $preview,
                'return_only' => $returnOnly];
            $refundManifest = $refund['manifest'];
        } catch (DomainError $error) {
            if ($error->errorCode !== 'FINANCIAL_REPORT_LIMIT_EXCEEDED') {
                throw $error;
            }
            $outstanding = ['available' => false, 'amount' => null, 'count' => null, 'period_basis' => 'ALL_PERIODS',
                'unavailable_reason' => 'SOURCE_LIMIT_EXCEEDED', 'preview' => null, 'return_only' => false];
            $refundManifest = [];
        }
        $selected = $periods !== [];
        $complete = $selected && $coverage;
        $collectionsComplete = $selected && $receipt['summary']['unavailable_count'] === 0;

        return ['checkout_collected' => ['available' => $complete, 'amount' => $complete ? $checkout : null,
            'basis' => 'IMMUTABLE_CHECKOUT', 'unavailable_reason' => $selected && ! $coverage ? 'MISSING_SETTLEMENT_COVERAGE' : null],
            'new_debt' => ['available' => $complete, 'amount' => $complete ? $debt : null,
                'purchase_count' => $complete ? $purchases : null, 'basis' => 'IMMUTABLE_CHECKOUT',
                'unavailable_reason' => $selected && ! $coverage ? 'MISSING_SETTLEMENT_COVERAGE' : null],
            'debt_collected' => ['available' => $collectionsComplete, 'amount' => $collectionsComplete ? $receipt['summary']['debt_collection_amount'] : null,
                'receipt_count' => $collectionsComplete ? $receiptCount : null, 'basis' => 'EFFECTIVE_RECEIPT_ORIGIN_PERIOD'],
            'return_debt_offset' => ['available' => $selected, 'amount' => $selected ? $offset : null, 'basis' => 'RETURN_POSTING_PERIOD'],
            'refund_outstanding' => $outstanding,
            'checkout_by_site' => $bySite, 'checkout_coverage_by_site' => $siteCoverage,
            'manifest' => [$manifest, $receipt['manifest'], $refundManifest]];
    }
}
