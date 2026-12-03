<?php

declare(strict_types=1);

namespace Tests\Concurrency\Payments\Reporting;

use App\Models\RefundObligation;
use App\Models\RefundPayout;
use App\Models\RequestResult;
use Tests\Feature\Payments\CashClose\CashCloseCommandTestCase;

final class ReportSnapshotTest extends CashCloseCommandTestCase
{
    public function test_four_adapters_share_one_repeatable_read_while_actual_payout_commits_in_another_process(): void
    {
        $receipt = $this->prepareCorrectionReceipt('1000000', '300000', '100000');
        $this->approveCorrection($this->createCorrection($this->correctionCustomerInput($receipt)));
        $obligation = RefundObligation::query()->sole();
        $intent = $this->createIntent($obligation);
        $race = (new ReportProcessHarness)->run('financial_one_rr_payout', ['site_id' => $this->site->id, 'shift_id' => $this->shift,
            'account_id' => $this->account()->id, 'cash_session_id' => $this->checkoutSession->id, 'actor_id' => $this->actor->id,
            'confirmation' => $this->confirmationInput($intent)]);
        $this->assertNotSame($race['a']['pid'], $race['b']['pid']);
        $this->assertNotSame($race['a']['connection_id'], $race['b']['connection_id']);
        $this->assertTrue($race['a']['snapshot_observed']);
        $reader = $race['a']['result'];
        $this->assertSame('REPEATABLE-READ', $reader['before']['isolation']);
        $this->assertSame($reader['before']['report_connection_id'], $reader['after']['report_connection_id']);
        $this->assertSame(['0', '200000', '100000'], [$reader['before']['refund']['actual_paid_amount'], $reader['before']['refund']['remaining_amount'], $reader['before']['refund']['reserved_amount']]);
        $this->assertSame(['300000', '100000', '200000'], [$reader['before']['cash'][0]['expected_amount'], $reader['before']['cash'][0]['reserved_amount'], $reader['before']['cash'][0]['available_amount']]);
        $this->assertSame(['100000', '100000', '0'], [$reader['after']['refund']['actual_paid_amount'], $reader['after']['refund']['remaining_amount'], $reader['after']['refund']['reserved_amount']]);
        $this->assertSame(['200000', '0', '200000'], [$reader['after']['cash'][0]['expected_amount'], $reader['after']['cash'][0]['reserved_amount'], $reader['after']['cash'][0]['available_amount']]);
        $this->assertSame($reader['before']['receipt'], $reader['after']['receipt']);
        $this->assertSame($reader['before']['handover'], $reader['after']['handover']);
        $this->assertSame('POSTED', $race['b']['result']['status']);
        foreach ($race as $worker) {
            $this->assertSame([0, 0, 1], [$worker['transaction_level'], $worker['report_transaction_level'], $worker['foreign_key_checks']]);
        }
        $this->assertSame(1, RefundPayout::query()->count());
        $this->assertSame(1, RequestResult::query()->where('request_key', 'report-snapshot-actual-payout')->count());
        $this->assertLedgersReconcile();
    }
}
