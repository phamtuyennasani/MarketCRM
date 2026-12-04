<?php

declare(strict_types=1);

namespace App\Modules\Reporting\Financial\Services;

use App\Modules\Payments\Refunds\Queries\RefundRows;
use App\Modules\Payments\Refunds\Services\ReturnFinancialState;
use Illuminate\Database\Connection;

final class RefundReportData
{
    public function __construct(private RefundRows $rows, private ReportRefundHistory $history, private ReturnFinancialState $returns) {}

    /** @param array<string,mixed> $filters
     * @param  list<string>|null  $periodIds
     * @return array{summary:array<string,mixed>,rows:list<array<string,mixed>>,manifest:array<string,mixed>}
     */
    public function capture(Connection $db, array $filters, ?array $periodIds): array
    {
        $window = new FinancialReportWindow($db, $filters, $periodIds);
        $query = $db->table('refund_obligations')->whereIn('site_id', $filters['site_ids']);
        if (isset($filters['customer_id'])) {
            $query->where('customer_id', $filters['customer_id']);
        }
        $obligations = $this->rows->query($query->limit(20001));
        FinancialReportWindow::limit(count($obligations));
        $summary = array_fill_keys(['opening_remaining_amount', 'approved_amount', 'actual_paid_amount', 'closing_remaining_amount',
            'remaining_amount', 'reserved_amount', 'available_amount', 'pending_review_amount', 'return_value_total', 'debt_cancel_amount'], '0');
        $summary += ['obligation_count' => 0, 'pending_review_count' => 0];
        $rows = $manifest = [];
        foreach ($obligations as $obligation) {
            $facts = $this->history->read($db, $obligation['id'], $filters['as_of']);
            if (! $facts['available']) {
                continue;
            }
            $creation = $facts['creation'];
            $table = $creation['source_type'] === 'CORRECTION' ? 'settlement_corrections' : 'return_financial_resolutions';
            $source = $this->rows->row($table, $creation['source_id'], $db->getName());
            $period = $source['posting_period_id'];
            $opening = $window->before($period, $creation['approved_at']) ? $creation['approved_amount'] : '0';
            $approved = $window->contains($period, $creation['approved_at']) ? $creation['approved_amount'] : '0';
            $actual = '0';
            foreach ($facts['payouts'] as $payout) {
                if ($window->before($payout['business_period_id'], $payout['posted_at'])) {
                    $opening = FinancialReportWindow::add($opening, '-'.$payout['amount']);
                }
                if ($window->contains($payout['business_period_id'], $payout['posted_at'])) {
                    $actual = FinancialReportWindow::add($actual, $payout['amount']);
                }
            }
            $closing = FinancialReportWindow::add(FinancialReportWindow::add($opening, $approved), '-'.$actual);
            $values = ['opening_remaining_amount' => $opening, 'approved_amount' => $approved, 'actual_paid_amount' => $actual,
                'closing_remaining_amount' => $closing, 'remaining_amount' => $facts['current']['remaining_amount'],
                'reserved_amount' => $facts['current']['reserved_amount'], 'available_amount' => $facts['current']['available_amount']];
            foreach ($values as $key => $value) {
                $summary[$key] = FinancialReportWindow::add($summary[$key], $value);
            }
            $summary['obligation_count']++;
            $rows[] = [...$values, 'row_type' => 'OBLIGATION', 'source_id' => $obligation['id'], 'site_id' => $creation['site_id'],
                'business_period_id' => $period, 'shift_id' => $source['posting_shift_id'], 'occurred_at' => $creation['approved_at'],
                'customer_id' => $creation['customer_id'], 'beneficiary_kind' => $creation['beneficiary_kind'], 'beneficiary_key' => $creation['beneficiary_key'],
                'recipient_reference' => $creation['recipient_reference'], 'source_type' => $creation['source_type'], 'decision_id' => $creation['source_id'],
                'status' => $facts['current']['status'], 'source_version' => $facts['current']['version'], 'intents' => $facts['intents'], 'payouts' => $facts['payouts']];
            $manifest[$obligation['id']] = $facts;
        }
        $pending = $this->rows->query($db->table('return_financial_resolutions')->whereIn('site_id', $filters['site_ids'])->limit(20001));
        FinancialReportWindow::limit(count($pending) + count($obligations));
        foreach ($pending as $header) {
            $state = $this->returns->read($header['id'], $db->getName());
            if (! ReportCommittedTime::visible($db, $header['create_request_result_id'], $filters['as_of']) || (isset($filters['customer_id']) && $header['customer_id'] !== $filters['customer_id'])) {
                continue;
            }
            $registeredAt = ReportCommittedTime::of($db, $header['create_request_result_id']);
            $approvedAt = $header['posted_at'];
            if ($approvedAt !== null && ReportCommittedTime::reached($db, $header['approve_request_result_id'], $approvedAt, $filters['as_of'])) {
                if ($window->contains($header['posting_period_id'], $approvedAt)) {
                    $summary['return_value_total'] = FinancialReportWindow::add($summary['return_value_total'], $header['return_value']);
                    $summary['debt_cancel_amount'] = FinancialReportWindow::add($summary['debt_cancel_amount'], $header['debt_cancel_amount'] ?? '0');
                }

                continue;
            }
            if (! $window->contains($header['source_period_id'], $registeredAt)) {
                continue;
            }
            $summary['pending_review_count']++;
            $summary['pending_review_amount'] = FinancialReportWindow::add($summary['pending_review_amount'], $header['return_value']);
            $rows[] = ['row_type' => 'PENDING_RETURN', 'source_id' => $header['id'], 'site_id' => $header['site_id'],
                'business_period_id' => $header['source_period_id'], 'shift_id' => $header['source_shift_id'], 'occurred_at' => $registeredAt,
                'customer_id' => $header['customer_id'], 'sale_id' => $header['sale_id'], 'return_value' => $header['return_value'], 'status' => 'PENDING_REVIEW'];
            $manifest[$header['id']] = ['source_fingerprint' => $state->body['resolution']['source_fingerprint'], 'selected_status' => 'PENDING_REVIEW'];
        }
        FinancialReportWindow::limit(count($rows));

        FinancialReportWindow::limitSources($manifest);

        return ['summary' => $summary, 'rows' => $rows, 'manifest' => $manifest];
    }
}
