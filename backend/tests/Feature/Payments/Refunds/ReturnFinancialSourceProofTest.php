<?php

declare(strict_types=1);

namespace Tests\Feature\Payments\Refunds;

use App\Models\RefundObligation;
use App\Models\ReturnFinancialResolution;
use App\Models\Sale;
use App\Modules\Inventory\Queries\ReadSnapshot;
use App\Modules\Payments\Refunds\Actions\PostRefundPayout;
use App\Modules\Payments\Refunds\Services\ReturnFinancialState;
use App\Modules\Payments\Refunds\Sources\ReturnFinancialSourceProof;
use App\Support\Commands\CommandContext;
use App\Support\Errors\DomainError;
use Illuminate\Support\Facades\DB;

/** Actual B13/B14/B16 commands precede every persisted-history tamper vector. */
/** Manual-approval cases import historical LEGACY_MANUAL_SPLIT checkpoints; new returns use DEBT_FIRST. */
final class ReturnFinancialSourceProofTest extends RefundsCommandTestCase
{
    private function registered(string $tendered = '250000'): ReturnFinancialResolution
    {
        $this->prepareCheckout();
        $sale = Sale::query()->findOrFail($this->checkout($tendered)['document_id']);

        return $this->receiveHistoricalManualSplitReturn($sale);
    }

    private function approved(): ReturnFinancialResolution
    {
        $resolution = $this->registered();
        $this->approveReturn($this->returnApprovalInput($resolution));

        return $resolution->fresh();
    }

    /** @return array<string,mixed> */
    private function proof(string $id): array
    {
        return app(ReadSnapshot::class)->run(fn () => app(ReturnFinancialSourceProof::class)->read($id)->body);
    }

    private function failsWithoutWrites(string $id, string $code): void
    {
        $before = $this->rowDigests();
        try {
            $this->proof($id);
            $this->fail('Expected independent source proof failure.');
        } catch (DomainError $error) {
            $this->assertSame($code, $error->errorCode);
        }
        $this->assertSame($before, $this->rowDigests());
    }

    public function test_cash_auto_registration_proves_the_real_outer_stock_result_and_is_read_only(): void
    {
        $resolution = $this->registered();
        $before = $this->rowDigests();
        $body = $this->proof($resolution->id);
        $this->assertSame('PENDING_REVIEW', $body['resolution']['status']);
        $this->assertSame('200000', $body['sale']['received_value']);
        $this->assertSame('400000', $body['sale']['value']);
        $this->assertSame('250000', $body['payment_basis']['effective_paid_amount']);
        $this->assertSame('AUTO', $body['resolution']['source_manifest']['registration_command']['mode']);
        $this->assertSame($before, $this->rowDigests());
    }

    public function test_fully_credit_checkout_has_a_genuine_snapshot_without_a_receipt_and_can_cancel_return_debt(): void
    {
        $resolution = $this->registered('0');
        $this->assertNull($resolution->payment_receipt_id);
        $this->assertNotNull($resolution->sale_settlement_snapshot_id);
        $this->approveReturn($this->returnApprovalInput($resolution, '0', '200000', '0', '400000'));
        $body = $this->proof($resolution->id);
        $this->assertSame('SETTLED', $body['resolution']['status']);
        $this->assertSame('0', $body['payment_basis']['effective_paid_amount']);
        $this->assertSame('400000', $body['payment_basis']['effective_credit_amount']);
        $this->assertNull($body['obligation']);
        $this->assertSame('-200000', DB::table('receivable_entries')->where('id', $body['resolution']['debt_entry_id'])->value('signed_amount'));
    }

    public function test_approval_history_keeps_captured_account_facts_after_a_later_real_collection(): void
    {
        $resolution = $this->approved();
        $before = $this->proof($resolution->id);
        $this->collect('50000', 'source-proof-later-collection');
        $after = $this->proof($resolution->id);
        $this->assertSame($before, $after);
        $current = app(ReadSnapshot::class)->run(fn () => app(ReturnFinancialState::class)->read($resolution->id)->body);
        $this->assertNotSame($before['account']['balance'], $current['account']['balance']);
        $this->assertSame('125000', $current['obligation']['creation']['approved_amount']);
    }

    public function test_creation_obligation_history_stays_identical_after_an_actual_partial_payout(): void
    {
        $resolution = $this->approved();
        $before = $this->proof($resolution->id);
        $obligation = RefundObligation::query()->findOrFail($resolution->refund_obligation_id);
        $intent = $this->createIntent($obligation, '100000', 'source-proof-intent');
        app(PostRefundPayout::class)->handle($this->actor, 'source-proof-payout', $this->confirmationInput($intent, '60000', true));
        $this->assertSame($before, $this->proof($resolution->id));
        $this->assertSame(['0', '125000', '0', 1], [$before['obligation']['paid_amount'], $before['obligation']['remaining_amount'],
            $before['obligation']['reserved_amount'], $before['obligation']['version']]);
        $this->assertSame(['60000', '65000', 3], [$obligation->fresh()->paid_amount, $obligation->fresh()->remaining_amount, $obligation->fresh()->version]);
    }

    public function test_complete_approval_result_rejects_extra_private_fields(): void
    {
        $resolution = $this->approved();
        $request = DB::table('request_results')->where('id', $resolution->approve_request_result_id)->first();
        $result = json_decode($request->result_payload, true, flags: JSON_THROW_ON_ERROR);
        DB::table('request_results')->where('id', $request->id)->update(['result_payload' => json_encode([...$result, 'cash_balance' => '123'], JSON_THROW_ON_ERROR)]);
        $this->failsWithoutWrites($resolution->id, 'REFUND_COMMAND_PROOF');
    }

    public function test_auto_create_result_cannot_silently_drop_its_exact_resolution_backlink(): void
    {
        $resolution = $this->registered();
        $request = DB::table('request_results')->where('id', $resolution->create_request_result_id)->first();
        $result = json_decode($request->result_payload, true, flags: JSON_THROW_ON_ERROR);
        unset($result['financial_resolution_id']);
        DB::table('request_results')->where('id', $request->id)->update(['result_payload' => json_encode($result, JSON_THROW_ON_ERROR)]);
        $this->failsWithoutWrites($resolution->id, 'REFUND_STOCK_CLAIM');
    }

    public function test_captured_math_facts_are_reconstructed_instead_of_trusting_a_matching_stored_plan(): void
    {
        $resolution = $this->approved();
        $manifest = $resolution->approval_manifest;
        $manifest['facts']['payment']['old_debt_collection'] = '999999';
        DB::table('return_financial_resolutions')->where('id', $resolution->id)->update(['approval_manifest' => json_encode($manifest, JSON_THROW_ON_ERROR)]);
        $this->failsWithoutWrites($resolution->id, 'RETURN_APPROVAL_FACTS');
    }

    public function test_original_preview_fingerprint_binds_the_complete_private_context(): void
    {
        $resolution = $this->approved();
        $manifest = $resolution->approval_manifest;
        $manifest['context']['cash']['balance'] = '999999';
        DB::table('return_financial_resolutions')->where('id', $resolution->id)->update(['approval_manifest' => json_encode($manifest, JSON_THROW_ON_ERROR)]);
        $this->failsWithoutWrites($resolution->id, 'RETURN_APPROVAL_CONTEXT');
    }

    public function test_an_approved_decision_cannot_be_removed_from_the_next_approval_prefix(): void
    {
        $resolution = $this->approved();
        $sale = Sale::query()->findOrFail($resolution->sale_id);
        $next = $this->receiveHistoricalManualSplitReturn($sale, '1', 'source-proof-second-return');
        $this->approveReturn($this->returnApprovalInput($next, '25000', '15000', '125000', '75000'), 'source-proof-second-approval');
        $next->refresh();
        $this->assertCount(1, $next->approval_manifest['source']['prior_resolutions']);
        $manifest = $next->approval_manifest;
        $manifest['source']['prior_resolutions'] = [];
        DB::table('return_financial_resolutions')->where('id', $next->id)->update(['approval_manifest' => json_encode($manifest, JSON_THROW_ON_ERROR)]);
        $this->failsWithoutWrites($next->id, 'RETURN_APPROVAL_HISTORY');
    }

    public function test_committed_header_never_authorizes_the_staged_entry_adapter(): void
    {
        $resolution = $this->approved();
        $before = $this->rowDigests();
        try {
            DB::transaction(fn () => app(ReturnFinancialSourceProof::class)->postingEntry($resolution->id,
                new CommandContext($this->actor->id, 'payments.return-resolutions.approve', 'refund-approval', $this->site->id)));
            $this->fail('A committed claim cannot create another staged ledger leg.');
        } catch (DomainError $error) {
            $this->assertSame('REFUND_CURRENT_CLAIM', $error->errorCode);
        }
        $this->assertSame($before, $this->rowDigests());
    }

    public function test_scalar_captured_account_is_a_typed_integrity_rejection(): void
    {
        $resolution = $this->approved();
        $manifest = $resolution->approval_manifest;
        $manifest['source']['account'] = 'forged-account';
        DB::table('return_financial_resolutions')->where('id', $resolution->id)->update(['approval_manifest' => json_encode($manifest, JSON_THROW_ON_ERROR)]);
        $this->failsWithoutWrites($resolution->id, 'RETURN_APPROVAL_PROOF');
    }

    public function test_scalar_opening_evidence_is_a_typed_integrity_rejection(): void
    {
        $resolution = $this->approved();
        $manifest = $resolution->approval_manifest;
        $manifest['evidence']['opening'] = 'forged-opening';
        DB::table('return_financial_resolutions')->where('id', $resolution->id)->update(['approval_manifest' => json_encode($manifest, JSON_THROW_ON_ERROR)]);
        $this->failsWithoutWrites($resolution->id, 'RETURN_APPROVAL_EVIDENCE');
    }
}
