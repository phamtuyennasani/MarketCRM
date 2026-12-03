<?php

declare(strict_types=1);

namespace Tests\Feature\Payments\Corrections;

use App\Models\CustomerSiteAccount;
use App\Models\RefundObligation;
use App\Models\SettlementCorrection;
use App\Models\User;
use App\Modules\Cash\Queries\CashReconciliation;
use App\Modules\Payments\Corrections\Queries\SettlementCorrectionReconciliation;
use App\Modules\Receivables\Queries\ReconcileReceivablesQuery;
use App\Support\Errors\DomainError;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;

final class SourceIntegrityTest extends CorrectionsCommandTestCase
{
    public function test_reconciliation_checks_virtual_and_materialized_roots_without_writing_any_rows(): void
    {
        $receipt = $this->prepareCorrectionReceipt();
        $before = $this->rowDigests();
        $result = app(SettlementCorrectionReconciliation::class)->reconcile();
        $this->assertTrue($result['ok'], json_encode($result['mismatches'], JSON_THROW_ON_ERROR));
        $this->assertSame(1, $result['counts']['receipts']);
        $this->assertSame(0, $result['counts']['roots']);
        $this->assertSame($before, $this->rowDigests());
        $source = $this->createCorrection($this->correctionAmountInput($receipt));
        $this->approveCorrection($source);
        $before = $this->rowDigests();
        $this->artisan('crm:reconcile-settlement-corrections')->assertSuccessful();
        $this->assertTrue(app(SettlementCorrectionReconciliation::class)->reconcile()['ok']);
        $this->assertLedgersReconcile();
        $this->assertSame($before, $this->rowDigests());
        $this->assertSame(1, (int) DB::selectOne('SELECT @@foreign_key_checks AS enabled')->enabled);
    }

    #[DataProvider('corruptions')]
    public function test_structurally_valid_source_tampering_is_detected_by_all_three_readonly_reconcilers(string $kind, string $expected): void
    {
        $receipt = $this->prepareCorrectionReceipt();
        $source = $this->createCorrection($this->correctionAmountInput($receipt));
        $this->approveCorrection($source);
        $source->refresh();
        $this->assertLedgersReconcile();
        $this->tamper($kind, $source);
        $before = $this->rowDigests();
        try {
            $this->effectiveReceipt($receipt);
            $this->fail('Corrupt source must fail closed.');
        } catch (DomainError $error) {
            $this->assertSame($expected, $error->errorCode);
        }
        $receivables = app(ReconcileReceivablesQuery::class)->read();
        $this->assertContains($expected, array_column($receivables, 'reason'));
        $cash = app(CashReconciliation::class)->reconcile();
        $this->assertFalse($cash['ok']);
        $this->assertContains($expected, array_column($cash['mismatches'], 'code'));
        $corrections = app(SettlementCorrectionReconciliation::class)->reconcile();
        $this->assertFalse($corrections['ok']);
        $this->assertContains($expected, array_column($corrections['mismatches'], 'code'));
        $this->artisan('crm:reconcile-settlement-corrections')->assertFailed();
        $this->assertSame($before, $this->rowDigests(), 'Readers and CLI must never repair corrupt history.');
        $this->assertSame(1, (int) DB::selectOne('SELECT @@foreign_key_checks AS enabled')->enabled);
    }

    public static function corruptions(): iterable
    {
        yield 'root fingerprint' => ['ROOT_HASH', 'CORRECTION_ROOT_TIP'];
        yield 'immutable request facts' => ['REQUEST_FACT', 'CORRECTION_REQUEST_FACTS'];
        yield 'posting account evidence' => ['POSTING_ACCOUNT', 'CORRECTION_EFFECT_PLAN'];
        yield 'result manifest' => ['AFTER_MANIFEST', 'CORRECTION_AFTER_MANIFEST'];
        yield 'posted claim payload' => ['CLAIM_PAYLOAD', 'CORRECTION_COMMAND_PROOF'];
        yield 'posted claim operation' => ['CLAIM_OPERATION', 'CORRECTION_COMMAND_PROOF'];
        yield 'typed ledger actor' => ['ENTRY_ACTOR', 'CORRECTION_ENTRY_SOURCE'];
    }

    public function test_cash_and_debt_projection_drift_are_detected_independently_of_valid_immutable_source(): void
    {
        $receipt = $this->prepareCorrectionReceipt();
        $source = $this->createCorrection($this->correctionAmountInput($receipt));
        $this->approveCorrection($source);
        DB::table('customer_site_accounts')->where('id', $this->account()->id)->increment('balance', 1);
        DB::table('cash_sessions')->where('id', $this->checkoutSession->id)->increment('posted_balance', 1);
        $before = $this->rowDigests();
        $this->assertSame('200000', $this->effectiveReceipt($receipt)->body['money']['retained']);
        $this->assertTrue(app(SettlementCorrectionReconciliation::class)->reconcile()['ok']);
        $this->assertContains('ACCOUNT_PROJECTION', array_column(app(ReconcileReceivablesQuery::class)->read(), 'reason'));
        $this->assertContains('CASH_SESSION_PROJECTION', array_column(app(CashReconciliation::class)->reconcile()['mismatches'], 'code'));
        $this->assertSame($before, $this->rowDigests());
    }

    public function test_partial_customer_then_amount_keeps_other_attribution_and_historical_refund_source(): void
    {
        $receipt = $this->prepareCorrectionReceipt(correctDebt: '100000');
        $first = $this->createCorrection($this->correctionCustomerInput($receipt, '200000'), 'partial-customer');
        $this->approveCorrection($first, 'approve-partial-customer');
        $state = $this->effectiveReceipt($receipt);
        $this->assertSame(['100000', '100000', '100000'], array_column($state->body['segments'], 'amount'));
        $refundId = $state->body['refunds'][0]['id'];
        $obligationId = $state->body['obligations'][0]['id'];
        $input = [...$this->correctionAmountInput($receipt, '250000'), 'selected_segment_id' => $state->body['segments'][0]['id']];
        $second = $this->createCorrection($input, 'partial-amount');
        $this->approveCorrection($second, 'approve-partial-amount');
        $after = $this->effectiveReceipt($receipt);
        $this->assertSame(['100000', '100000', '50000'], array_column($after->body['segments'], 'amount'));
        $this->assertSame('950000', $this->account()->balance);
        $this->assertSame('0', CustomerSiteAccount::query()->where('customer_id', $this->correctCustomer?->id)->where('site_id', $this->site->id)->sole()->balance);
        $this->assertSame($refundId, $after->body['refunds'][0]['id']);
        $this->assertSame($obligationId, $after->body['obligations'][0]['id']);
        $this->assertSame(1, RefundObligation::query()->count());
        $this->assertSame('100000', RefundObligation::query()->sole()->remaining_amount);
        $this->assertTrue(app(SettlementCorrectionReconciliation::class)->reconcile()['ok']);
        $this->assertLedgersReconcile();
    }

    public function test_zero_repeated_zero_then_positive_uses_verified_ancestor_with_native_foreign_keys_on(): void
    {
        $receipt = $this->prepareCorrectionReceipt();
        $original = $this->rowDigests(['payment_receipts', 'receipt_components', 'cash_events', 'sale_settlement_snapshots', 'stock_events', 'stock_movements']);
        $ancestor = $this->effectiveReceipt($receipt)->body['segments'][0]['id'];
        foreach (['0', '0', '100000'] as $index => $amount) {
            $source = $this->createCorrection($this->correctionAmountInput($receipt, $amount), 'zero-request-'.$index);
            $this->approveCorrection($source, 'zero-approve-'.$index);
            $this->assertTrue(app(SettlementCorrectionReconciliation::class)->reconcile()['ok']);
        }
        $after = $this->effectiveReceipt($receipt);
        $this->assertSame(4, $after->body['source_version']);
        $this->assertSame('100000', $after->body['money']['retained']);
        $this->assertSame($ancestor, $after->body['segments'][0]['parent_segment_id']);
        $this->assertSame(1, $after->body['segments'][0]['parent_revision']);
        $this->assertSame('900000', $this->account()->balance);
        $this->assertSame($original, $this->rowDigests(array_keys($original)));
        $this->assertSame(1, (int) DB::selectOne('SELECT @@foreign_key_checks AS enabled')->enabled);
        $this->assertLedgersReconcile();
    }

    private function tamper(string $kind, SettlementCorrection $source): void
    {
        switch ($kind) {
            case 'ROOT_HASH':
                DB::table('settlement_correction_roots')->where('id', $source->root_id)->update(['manifest_fingerprint' => str_repeat('b', 64)]);
                break;
            case 'REQUEST_FACT':
                $request = $source->normalized_requested_changes;
                $request['amount_tendered'] = '199999';
                DB::table('settlement_corrections')->where('id', $source->id)->update(['normalized_requested_changes' => json_encode($request, JSON_THROW_ON_ERROR)]);
                break;
            case 'POSTING_ACCOUNT':
                $posting = $source->posting_manifest;
                $posting['accounts'][0]['balance'] = '700001';
                DB::table('settlement_corrections')->where('id', $source->id)->update(['posting_manifest' => json_encode($posting, JSON_THROW_ON_ERROR)]);
                break;
            case 'AFTER_MANIFEST':
                $manifest = $source->after_manifest;
                $manifest['money']['retained'] = '199999';
                DB::table('settlement_corrections')->where('id', $source->id)->update(['after_manifest' => json_encode($manifest, JSON_THROW_ON_ERROR)]);
                break;
            case 'CLAIM_PAYLOAD':
                DB::table('request_results')->where('id', $source->approve_request_result_id)->update(['result_payload' => json_encode(['document_id' => $source->receipt_id], JSON_THROW_ON_ERROR)]);
                break;
            case 'CLAIM_OPERATION':
                DB::table('request_results')->where('id', $source->approve_request_result_id)->update(['operation' => 'payments.settlement-corrections.forged']);
                break;
            case 'ENTRY_ACTOR':
                DB::table('receivable_entries')->where('settlement_correction_id', $source->id)->update(['actor_id' => User::factory()->create()->id]);
                break;
        }
    }
}
