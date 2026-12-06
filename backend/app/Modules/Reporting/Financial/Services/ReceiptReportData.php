<?php

declare(strict_types=1);

namespace App\Modules\Reporting\Financial\Services;

use App\Modules\Payments\Refunds\Queries\RefundRows;
use Illuminate\Database\Connection;

final class ReceiptReportData
{
    public function __construct(private RefundRows $rows, private ReportReceiptHistory $history) {}

    /** ST-001 only needs receipt-origin period amounts. Full reports retain cross-period correction candidates.
     * @param  array<string,mixed>  $filters
     * @param  list<string>|null  $periodIds
     * @return array{summary:array<string,mixed>,rows:list<array<string,mixed>>,manifest:array<string,mixed>}
     */
    public function capture(Connection $db, array $filters, ?array $periodIds, bool $originPeriodOnly = false): array
    {
        $window = new FinancialReportWindow($db, $filters, $periodIds);
        $receipts = $this->rows->query($db->table('payment_receipts')->whereIn('site_id', $filters['site_ids'])
            ->when($originPeriodOnly && $periodIds !== null, fn ($query) => $query->whereIn('business_period_id', $periodIds))
            ->limit(20001));
        FinancialReportWindow::limit(count($receipts));
        $summary = array_fill_keys(['current_sale_amount', 'debt_collection_amount', 'historical_refund_amount', 'classified_received_amount', 'retained_amount',
            'correction_current_sale_delta', 'correction_debt_collection_delta', 'correction_refund_delta', 'correction_retained_delta'], '0');
        $summary += ['receipt_count' => 0, 'correction_count' => 0, 'unavailable_count' => 0];
        $rows = $manifest = [];
        foreach ($receipts as $receipt) {
            $facts = $this->history->read($db, $receipt['id'], $filters['as_of'], $filters['mode']);
            if (! ReportCommittedTime::reached($db, $receipt['request_result_id'], $receipt['posted_at'], $filters['as_of'])) {
                continue;
            }
            $sale = $receipt['sale_id'] === null ? null : $db->table('sales')->where('id', $receipt['sale_id'])->first();
            $seller = $sale?->seller_id;
            if ((isset($filters['seller_id']) && $seller !== $filters['seller_id'])
                || (isset($filters['collector_id']) && $receipt['posted_by'] !== $filters['collector_id'])) {
                continue;
            }
            $base = ['site_id' => $receipt['site_id'], 'receipt_id' => $receipt['id'], 'code' => $receipt['code'], 'sale_id' => $receipt['sale_id'],
                'collector_id' => $receipt['posted_by'], 'seller_id' => $seller, 'origin_period_id' => $receipt['business_period_id']];
            if ($window->contains($receipt['business_period_id'], $receipt['posted_at'])) {
                if (! $facts['available']) {
                    $summary['unavailable_count']++;
                    $rows[] = [...$base, 'row_type' => 'RECEIPT', 'source_id' => $receipt['id'], 'available' => false, 'unavailable_reason' => $facts['reason'],
                        'business_period_id' => $receipt['business_period_id'], 'shift_id' => $receipt['shift_id'], 'occurred_at' => $receipt['posted_at']];
                } else {
                    $state = $facts['state'];
                    $parts = $state->body['segments'];
                    if (isset($filters['customer_id'])) {
                        $parts = array_values(array_filter($parts, fn (array $s): bool => $s['customer_id'] === $filters['customer_id']));
                    }
                    $amounts = ['CURRENT_SALE' => '0', 'DEBT_COLLECTION' => '0', 'REFUND_PAYABLE' => '0'];
                    foreach ($parts as $part) {
                        $amounts[$part['kind']] = FinancialReportWindow::add($amounts[$part['kind']], $part['amount']);
                    }
                    if (! isset($filters['customer_id']) || $parts !== []) {
                        $values = ['current_sale_amount' => $amounts['CURRENT_SALE'], 'debt_collection_amount' => $amounts['DEBT_COLLECTION'], 'historical_refund_amount' => $amounts['REFUND_PAYABLE']];
                        $values['classified_received_amount'] = FinancialReportWindow::add($values['current_sale_amount'], $values['debt_collection_amount']);
                        $values['retained_amount'] = FinancialReportWindow::add($values['classified_received_amount'], $values['historical_refund_amount']);
                        foreach ($values as $key => $amount) {
                            $summary[$key] = FinancialReportWindow::add($summary[$key], $amount);
                        }
                        $summary['receipt_count']++;
                        $rows[] = [...$base, ...$values, 'row_type' => 'RECEIPT', 'source_id' => $receipt['id'], 'available' => true,
                            'business_period_id' => $receipt['business_period_id'], 'shift_id' => $receipt['shift_id'], 'occurred_at' => $receipt['posted_at'],
                            'source_version' => $state->body['source_version'], 'source_fingerprint' => $state->fingerprint, 'segments' => $parts,
                            'amount_tendered' => $state->body['money']['amount_tendered'], 'change_amount' => $state->body['money']['change'], 'cash_count_id' => $facts['count_id']];
                        $manifest[$receipt['id']] = $state->manifest();
                    }
                }
            }
            foreach ($facts['corrections'] as $source) {
                if (! $window->contains($source['posting_period_id'], $source['posted_at'])
                    || ! ReportCommittedTime::visible($db, $source['approve_request_result_id'], $filters['as_of'])) {
                    continue;
                }
                if (isset($filters['customer_id'])) {
                    $customers = array_column($source['before_manifest']['segments'], 'customer_id');
                    $customers = [...$customers, ...array_column($source['after_manifest']['segments'], 'customer_id')];
                    if (! in_array($filters['customer_id'], $customers, true)) {
                        continue;
                    }
                }
                $deltas = [];
                foreach (['current_sale', 'debt_collection', 'refund', 'retained'] as $kind) {
                    $key = 'correction_'.$kind.'_delta';
                    $delta = isset($filters['customer_id']) ? self::customerDelta($source, $filters['customer_id'], $kind) : $source[$kind.'_delta'];
                    $deltas[$key] = $delta;
                    $summary[$key] = FinancialReportWindow::add($summary[$key], $delta);
                }
                $summary['correction_count']++;
                $rows[] = [...$base, ...$deltas, 'row_type' => 'CORRECTION', 'source_id' => $source['id'], 'business_period_id' => $source['posting_period_id'],
                    'shift_id' => $source['posting_shift_id'], 'occurred_at' => $source['posted_at'], 'actor_id' => $source['approved_by'],
                    'source_version' => $source['result_source_version'], 'source_fingerprint' => $source['after_manifest']['fingerprint']];
                $manifest[$source['id']] = ['id' => $source['id'], 'revision' => $source['result_source_version'], 'fingerprint' => $source['after_manifest']['fingerprint']];
            }
        }
        FinancialReportWindow::limit(count($rows));

        FinancialReportWindow::limitSources($manifest);

        return ['summary' => $summary, 'rows' => $rows, 'manifest' => $manifest];
    }

    /** @param array<string,mixed> $source */
    private static function customerDelta(array $source, string $customerId, string $kind): string
    {
        $totals = [];
        $segmentKind = match ($kind) {
            'current_sale' => 'CURRENT_SALE', 'debt_collection' => 'DEBT_COLLECTION', 'refund' => 'REFUND_PAYABLE', 'retained' => null,
            default => throw new \LogicException('Unknown correction classification.'),
        };
        foreach (['before_manifest', 'after_manifest'] as $phase) {
            $total = '0';
            foreach ($source[$phase]['segments'] as $part) {
                if ($part['customer_id'] === $customerId && ($segmentKind === null || $part['kind'] === $segmentKind)) {
                    $total = FinancialReportWindow::add($total, $part['amount']);
                }
            }
            $totals[$phase] = $total;
        }

        return FinancialReportWindow::add($totals['after_manifest'], '-'.$totals['before_manifest']);
    }
}
