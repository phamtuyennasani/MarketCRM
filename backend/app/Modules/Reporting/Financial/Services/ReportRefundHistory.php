<?php

declare(strict_types=1);

namespace App\Modules\Reporting\Financial\Services;

use App\Modules\Payments\Refunds\Services\RefundObligationState;
use Illuminate\Database\Connection;

final class ReportRefundHistory
{
    public function __construct(private RefundObligationState $state) {}

    /** @return array<string,mixed> */
    public function read(Connection $db, string $id, string $asOf): array
    {
        $verified = $this->state->read($id, $db->getName());
        $creation = $verified->creation;
        if (! ReportCommittedTime::reached($db, $creation['request_result_id'], $creation['approved_at'], $asOf)) {
            return ['available' => false];
        }
        $steps = [];
        $payouts = array_column($verified->payouts, null, 'id');
        foreach ($verified->intents as $intent) {
            $steps[] = ['kind' => 'CREATE', 'before' => $intent['created_obligation_version_before'], 'at' => ReportCommittedTime::of($db, $intent['create_request_result_id']),
                'completed_at' => ReportCommittedTime::of($db, $intent['create_request_result_id']), 'intent' => $intent];
            if ($intent['status'] !== 'PENDING_CONFIRMATION') {
                $at = $intent['status'] === 'POSTED' ? $payouts[$intent['payout_id']]['posted_at'] : $intent['finalized_at'];
                $steps[] = ['kind' => $intent['status'] === 'POSTED' ? 'POST' : 'CANCEL', 'before' => $intent['finalized_obligation_version_before'],
                    'at' => $at, 'completed_at' => ReportCommittedTime::of($db, $intent['finalize_request_result_id']), 'intent' => $intent];
            }
        }

        return self::select($creation, $steps, $payouts, $asOf);
    }

    /** Pure fold over an already fully proven graph; never used instead of RefundObligationState.
     * @param  array<string,mixed>  $creation
     * @param  list<array<string,mixed>>  $steps
     * @param  array<string,array<string,mixed>>  $payouts
     * @return array<string,mixed>
     */
    public static function select(array $creation, array $steps, array $payouts, string $asOf): array
    {
        usort($steps, fn (array $a, array $b): int => $a['before'] <=> $b['before']);
        $paid = $reserved = '0';
        $version = 1;
        $active = $selected = $history = [];
        $future = false;
        foreach ($steps as $step) {
            $include = FinancialReportWindow::instant($step['at']) <= FinancialReportWindow::instant($asOf)
                && FinancialReportWindow::instant($step['completed_at']) <= FinancialReportWindow::instant($asOf);
            FinancialReportWindow::check(! ($include && $future));
            if (! $include) {
                $future = true;

                continue;
            }
            FinancialReportWindow::check($step['before'] === $version);
            $intent = $step['intent'];
            $history[] = ['kind' => $step['kind'], 'version_before' => $version, 'version_after' => $version + 1,
                'intent_id' => $intent['id'], 'at' => $step['at'], 'completed_at' => $step['completed_at']];
            if ($step['kind'] === 'CREATE') {
                $active[$intent['id']] = ['id' => $intent['id'], 'amount' => $intent['amount'], 'cash_session_id' => $intent['cash_session_id'],
                    'shift_id' => $intent['shift_id'], 'business_period_id' => $intent['business_period_id'], 'cashier_id' => $intent['cashier_id'],
                    'status' => 'PENDING_CONFIRMATION', 'version' => 1];
                $reserved = FinancialReportWindow::add($reserved, $intent['amount']);
            } else {
                FinancialReportWindow::check(isset($active[$intent['id']]));
                unset($active[$intent['id']]);
                $reserved = FinancialReportWindow::add($reserved, '-'.$intent['amount']);
                if ($step['kind'] === 'POST') {
                    $payout = $payouts[$intent['payout_id']];
                    $paid = FinancialReportWindow::add($paid, $payout['amount']);
                    $selected[] = $payout;
                }
            }
            $version++;
        }
        $remaining = FinancialReportWindow::add($creation['approved_amount'], '-'.$paid);
        $available = FinancialReportWindow::add($remaining, '-'.$reserved);
        FinancialReportWindow::check(! str_starts_with($available, '-'));

        return ['available' => true, 'creation' => $creation, 'current' => ['version' => $version, 'approved_amount' => $creation['approved_amount'],
            'paid_amount' => $paid, 'remaining_amount' => $remaining, 'reserved_amount' => $reserved, 'available_amount' => $available,
            'status' => $remaining === '0' ? 'SETTLED' : ($paid === '0' ? 'APPROVED_PENDING_PAYOUT' : 'PARTIALLY_PAID')],
            'intents' => array_values($active), 'payouts' => $selected, 'history' => $history];
    }
}
