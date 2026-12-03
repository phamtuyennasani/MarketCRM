<?php

declare(strict_types=1);

namespace App\Modules\Reporting\Financial\Services;

use Illuminate\Database\Connection;

/** Resolve primary command identity after the caller has proved the complete cash graph. */
final class ReportCashEventTime
{
    /** @param array<string,mixed> $event */
    public static function claimId(Connection $db, array $event): string
    {
        $source = match ($event['event_type']) {
            'CUSTOMER_RECEIPT' => ['payment_receipts', $event['payment_receipt_id'], 'request_result_id'],
            'REFUND_PAYOUT' => ['refund_payouts', $event['refund_payout_id'], 'request_result_id'],
            'MID_SHIFT_REMITTANCE' => ['cash_fund_movements', $event['cash_fund_movement_id'], 'finalize_request_result_id'],
            'OPENING', 'FUNDING' => null,
            default => throw new \LogicException('Verified cash event type is unsupported.'),
        };
        if ($source !== null) {
            return FinancialReportWindow::id($db->table($source[0])->where('id', FinancialReportWindow::id($source[1]))->value($source[2]));
        }
        $query = $db->table('request_results')->where('site_id', $event['site_id'])->where('actor_user_id', $event['actor_id']);
        if ($event['event_type'] === 'OPENING') {
            $query->where('operation', 'shifts.open')->where('result_reference', $event['shift_id']);
        } else {
            $query->where('operation', 'cash.sessions.fund')->where('result_reference', $event['cash_session_id'])
                ->where('result_payload->cash_source_use_id', $event['cash_source_use_id']);
        }
        $ids = $query->pluck('id');
        FinancialReportWindow::check($ids->count() === 1);

        return FinancialReportWindow::id($ids->first());
    }

    /** @param array<string,mixed> $event */
    public static function visible(Connection $db, array $event, string $asOf): bool
    {
        return ReportCommittedTime::reached($db, self::claimId($db, $event), $event['posted_at'], $asOf);
    }
}
