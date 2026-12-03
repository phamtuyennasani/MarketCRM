<?php

declare(strict_types=1);

namespace App\Modules\Reporting\Financial\Services;

use App\Models\CashCount;
use App\Modules\Payments\CashClose\Services\CashCountState;
use App\Modules\Payments\CashClose\Services\CashFundMovementState;
use App\Modules\Payments\Refunds\Queries\RefundRows;
use App\Modules\Payments\Refunds\Services\CashProjectionHistory;
use App\Modules\Payments\Refunds\Services\CashReservationState;
use Brick\Math\BigInteger;
use Illuminate\Database\Connection;

final class CashReportData
{
    public function __construct(private RefundRows $rows, private CashReservationState $cash, private CashProjectionHistory $history,
        private CashCountState $counts, private ReportRefundHistory $refunds, private CashFundMovementState $movements) {}

    /** @param array<string,mixed> $filters
     * @param  list<string>|null  $periodIds
     * @return array{summary:array<string,mixed>,rows:list<array<string,mixed>>,manifest:array<string,mixed>}
     */
    public function capture(Connection $db, array $filters, ?array $periodIds): array
    {
        $window = new FinancialReportWindow($db, $filters, $periodIds);
        $sessions = $this->rows->query($db->table('cash_sessions')->whereIn('site_id', $filters['site_ids'])->limit(20001));
        FinancialReportWindow::limit(count($sessions));
        $summary = ['session_count' => 0, 'unavailable_count' => 0, 'actual_payout_amount' => '0', 'actual_remittance_amount' => '0',
            'retained_receipts_amount' => '0', 'applied_retained_delta' => '0', 'difference_amount' => '0'];
        $rows = $manifest = [];
        foreach ($sessions as $session) {
            $this->cash->read($session['id'], $db->getName());
            if (! $window->visible($session['opened_at']) || ($periodIds !== null && ! in_array($session['business_period_id'], $periodIds, true))) {
                continue;
            }
            $events = $this->rows->read('cash_events', $db->getName(), ['cash_session_id' => $session['id']]);
            usort($events, fn (array $a, array $b): int => BigInteger::of($a['sequence'])->compareTo($b['sequence']));
            $selected = [];
            $future = false;
            foreach ($events as $event) {
                $include = ReportCashEventTime::visible($db, $event, $filters['as_of']);
                FinancialReportWindow::check(! ($include && $future));
                if ($include) {
                    $selected[] = $event;
                } else {
                    $future = true;
                }
            }
            if ($selected === []) {
                continue;
            }
            $windowActivity = false;
            foreach ($selected as $event) {
                $windowActivity = $windowActivity || $window->contains($event['business_period_id'], $event['posted_at']);
            }
            $corrections = $this->rows->read('settlement_corrections', $db->getName(), ['cash_effect_session_id' => $session['id'], 'cash_projection_applied' => true]);
            $corrections = array_values(array_filter($corrections, fn (array $s): bool => ReportCommittedTime::reached($db, $s['approve_request_result_id'], $s['posted_at'], $filters['as_of'])));
            foreach ($corrections as $correction) {
                $windowActivity = $windowActivity || $window->contains($correction['posting_period_id'], $correction['posted_at']);
            }
            $prefix = $this->history->prefix($session['id'], count($selected) + count($corrections), (string) count($selected), $db->getName());
            $prefixIds = array_column(array_filter($this->rows->read('settlement_corrections', $db->getName(), ['cash_effect_session_id' => $session['id'], 'cash_projection_applied' => true]),
                fn (array $s): bool => $s['cash_version_after'] <= $prefix['version']), 'id');
            $selectedIds = array_column($corrections, 'id');
            sort($prefixIds, SORT_STRING);
            sort($selectedIds, SORT_STRING);
            FinancialReportWindow::check($prefixIds === $selectedIds);
            $count = null;
            $basis = 'OPEN';
            foreach (CashCount::on($db->getName())->where('cash_session_id', $session['id'])->orderBy('id')->get() as $model) {
                $proven = $this->counts->read($model, $db->getName());
                $header = $proven['count'];
                if (! ReportCommittedTime::reached($db, $header['begin_request_result_id'], $header['cutoff_at'], $filters['as_of'])) {
                    continue;
                }
                $windowActivity = $windowActivity || $window->contains($header['business_period_id'], $header['cutoff_at']);
                if ($header['status'] === 'CANCELLED' && ReportCommittedTime::reached($db, $header['current_request_result_id'], $header['cancelled_at'], $filters['as_of'])) {
                    $windowActivity = $windowActivity || $window->contains($header['business_period_id'], $header['cancelled_at']);

                    continue;
                }
                $basis = 'COUNTING';
                if ($header['status'] === 'POSTED' && ReportCommittedTime::reached($db, $header['close_request_result_id'], $header['posted_at'], $filters['as_of'])) {
                    $windowActivity = $windowActivity || $window->contains($header['business_period_id'], $header['posted_at']);
                    $count = $proven;
                    $basis = 'CLOSED';
                    break;
                }
            }
            if (isset($filters['from_at']) && ! $windowActivity) {
                continue;
            }
            if ($count === null && ($filters['mode'] === 'ORIGINAL' || ($session['state'] === 'CLOSED' && $window->visible($session['closed_at']) && $basis === 'OPEN'))) {
                $basis = 'LEGACY_UNAVAILABLE';
                $summary['unavailable_count']++;
            }
            $totals = ['opening_amount' => '0', 'funding_amount' => '0', 'retained_receipts_amount' => '0', 'actual_payout_amount' => '0',
                'actual_remittance_amount' => '0', 'applied_retained_delta' => '0'];
            foreach ($selected as $event) {
                $key = match ($event['event_type']) {
                    'OPENING' => 'opening_amount', 'FUNDING' => 'funding_amount', 'CUSTOMER_RECEIPT' => 'retained_receipts_amount',
                    'REFUND_PAYOUT' => 'actual_payout_amount', 'MID_SHIFT_REMITTANCE' => 'actual_remittance_amount',
                    default => throw new \LogicException('Verified cash event type is unsupported.'),
                };
                $amount = ltrim($event['signed_amount'], '-');
                $totals[$key] = FinancialReportWindow::add($totals[$key], $amount);
                if (array_key_exists($key, $summary) && $window->contains($event['business_period_id'], $event['posted_at'])) {
                    $summary[$key] = FinancialReportWindow::add($summary[$key], $amount);
                }
            }
            foreach ($corrections as $correction) {
                $totals['applied_retained_delta'] = FinancialReportWindow::add($totals['applied_retained_delta'], $correction['cash_delta']);
                if ($window->contains($correction['posting_period_id'], $correction['posted_at'])) {
                    $summary['applied_retained_delta'] = FinancialReportWindow::add($summary['applied_retained_delta'], $correction['cash_delta']);
                }
            }
            $reserved = $count === null ? $this->reserved($db, $session['id'], $filters['as_of']) : '0';
            $summary['session_count']++;
            $difference = $count['count']['difference_amount'] ?? null;
            if ($difference !== null && $window->contains($session['business_period_id'], $count['count']['posted_at'])) {
                $summary['difference_amount'] = FinancialReportWindow::add($summary['difference_amount'], $difference);
            }
            $rows[] = [...$totals, 'row_type' => 'SESSION', 'source_id' => $session['id'], 'site_id' => $session['site_id'],
                'business_period_id' => $session['business_period_id'], 'shift_id' => $session['shift_id'], 'occurred_at' => $session['opened_at'],
                'responsible_user_id' => $session['responsible_user_id'], 'basis' => $basis, 'cash_count_id' => $count['count']['id'] ?? null,
                'expected_amount' => $basis === 'LEGACY_UNAVAILABLE' ? null : ($count['count']['expected_amount'] ?? $prefix['balance']),
                'counted_amount' => $count['count']['counted_amount'] ?? null, 'difference_amount' => $difference,
                'reserved_amount' => $reserved, 'available_amount' => $basis === 'OPEN' ? FinancialReportWindow::add($prefix['balance'], '-'.$reserved) : null,
                'source_version' => $count['count']['version'] ?? $prefix['version']];
            $manifest[$session['id']] = ['events' => $selected, 'corrections' => $corrections, 'prefix' => $prefix,
                'cash_count_id' => $count['count']['id'] ?? null, 'cutoff_fingerprint' => $count['count']['cutoff_fingerprint'] ?? null, 'reserved_amount' => $reserved];
        }

        FinancialReportWindow::limitSources($manifest);

        return ['summary' => $summary, 'rows' => $rows, 'manifest' => $manifest];
    }

    private function reserved(Connection $db, string $id, string $asOf): string
    {
        $amount = '0';
        $obligations = $db->table('refund_payout_intents')->where('cash_session_id', $id)->distinct()->pluck('obligation_id');
        foreach ($obligations as $obligationId) {
            $history = $this->refunds->read($db, $obligationId, $asOf);
            foreach ($history['intents'] ?? [] as $intent) {
                if ($intent['cash_session_id'] === $id) {
                    $amount = FinancialReportWindow::add($amount, $intent['amount']);
                }
            }
        }
        foreach ($this->rows->read('cash_fund_movements', $db->getName(), ['cash_session_id' => $id]) as $movement) {
            $this->movements->read($movement['id'], $db->getName());
            if (! ReportCommittedTime::visible($db, $movement['create_request_result_id'], $asOf)) {
                continue;
            }
            if ($movement['finalize_request_result_id'] === null
                || ! ReportCommittedTime::reached($db, $movement['finalize_request_result_id'], $movement['finalized_at'], $asOf)) {
                $amount = FinancialReportWindow::add($amount, $movement['amount']);
            }
        }

        return $amount;
    }
}
