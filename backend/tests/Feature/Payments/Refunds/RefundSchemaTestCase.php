<?php

declare(strict_types=1);

namespace Tests\Feature\Payments\Refunds;

use App\Models\SaleReturn;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\Feature\Payments\Corrections\CorrectionSchemaTestCase;
use Tests\Support\TestSchemaLifecycle;

/** Native physical-constraint fixtures; never evidence of public approval/payout acceptance. */
abstract class RefundSchemaTestCase extends CorrectionSchemaTestCase
{
    protected const M10 = '2026_12_03_030000_create_return_refund_tables';

    protected function setUp(): void
    {
        parent::setUp();
        if (! Schema::hasTable('return_financial_resolutions')) {
            $this->assertDdlOwner();
            TestSchemaLifecycle::invalidate();
            $this->artisan('migrate', ['--path' => [$this->m10Path()], '--realpath' => true, '--force' => true])->assertSuccessful();
        }
    }

    protected function m10Path(): string
    {
        $main = database_path('migrations/payments/'.self::M10.'.php');

        return is_file($main) ? $main : base_path('../.runtime/b16-schema-draft/'.self::M10.'.php');
    }

    /** @param array<string,mixed> $values */
    protected function resolution(array $values = []): string
    {
        $sale = $this->checkoutSchemaSale();
        $source = SaleReturn::factory()->create(['sale_id' => $sale->id, 'created_by' => $this->actor->id,
            'total_original_amount' => $values['return_value'] ?? '100000', 'total_effective_amount' => $values['return_value'] ?? '100000']);

        return $this->row('return_financial_resolutions', ['code' => 'RF-'.Str::uuid(), 'sale_id' => $sale->id,
            'site_id' => $this->site->id, 'source_kind' => 'RETURN', 'source_id' => $source->id, 'sale_return_id' => $source->id,
            'source_shift_id' => $source->shift_id, 'source_period_id' => $source->business_period_id, 'source_version' => 1,
            'source_fingerprint' => $source->source_fingerprint, 'basis_kind' => 'LEGACY', 'customer_id' => $this->customer->id,
            'account_id' => $this->schemaAccount, 'created_by' => $this->actor->id,
            'create_request_result_id' => $this->checkoutSchemaRequest('payments.return-resolutions.register'),
            'return_value' => '100000', 'source_manifest' => '{}', 'reason' => 'Verified physical source registration', ...$values]);
    }

    /** @param array<string,mixed> $values @return array<string,mixed> */
    protected function approvalValues(array $values = []): array
    {
        return ['status' => 'POSTING', 'posting_shift_id' => $this->schemaSession['shift']->id,
            'posting_period_id' => $this->schemaSession['shift']->business_period_id, 'posting_cash_session_id' => $this->schemaSession['id'],
            'approved_by' => $this->actor->id, 'approved_at' => $this->stamp,
            'approve_request_result_id' => $this->checkoutSchemaRequest('payments.return-resolutions.approve'),
            'approval_manifest' => '{}', 'normalized_approval' => '{}', 'evidence_refs' => '[]', 'evidence_note' => 'Verified paid evidence',
            'confirmed_remaining_paid_amount' => '400000', 'confirmed_remaining_unpaid_amount' => '0',
            'confirmed_paid_amount' => '100000', 'confirmed_unpaid_amount' => '0', 'refund_amount' => '100000', 'debt_cancel_amount' => '0',
            'effective_sale_total' => '400000', 'prior_refund_amount' => '0', 'prior_debt_cancel_amount' => '0',
            'beneficiary_kind' => 'CUSTOMER', 'beneficiary_key' => $this->customer->id, ...$values];
    }

    /** @param array<string,mixed> $values */
    protected function stageResolution(string $id, array $values = []): void
    {
        DB::table('return_financial_resolutions')->where('id', $id)->update($this->approvalValues($values));
    }

    /** @param array<string,mixed> $values */
    protected function returnObligation(string $resolution, array $values = []): string
    {
        $row = DB::table('return_financial_resolutions')->where('id', $resolution)->firstOrFail();

        return $this->row('refund_obligations', ['source_type' => 'RETURN', 'source_id' => $resolution,
            'return_financial_resolution_id' => $resolution, 'receipt_kind' => null, 'correction_refund_source_id' => null,
            'site_id' => $row->site_id, 'sale_id' => $row->sale_id, 'customer_id' => $row->customer_id,
            'beneficiary_kind' => $row->beneficiary_kind, 'beneficiary_key' => $row->beneficiary_key,
            'recipient_reference' => $row->recipient_reference, 'approved_amount' => $row->refund_amount,
            'remaining_amount' => $row->refund_amount, 'approved_by' => $row->approved_by, 'approved_at' => $row->approved_at,
            'request_result_id' => $row->approve_request_result_id, ...$values]);
    }

    /** @return array{resolution:string,obligation:string} */
    protected function approvedReturn(): array
    {
        $resolution = $this->resolution();
        $this->stageResolution($resolution);
        $obligation = $this->returnObligation($resolution);
        DB::table('return_financial_resolutions')->where('id', $resolution)->update(['status' => 'APPROVED_PENDING_PAYOUT',
            'version' => 2, 'posted_at' => $this->stamp, 'refund_obligation_id' => $obligation]);

        return ['resolution' => $resolution, 'obligation' => $obligation];
    }

    /** @param array<string,mixed> $values */
    protected function payoutIntent(string $obligation, array $values = []): string
    {
        return $this->row('refund_payout_intents', ['code' => 'PI-'.Str::uuid(), 'obligation_id' => $obligation,
            'site_id' => $this->site->id, 'cash_session_id' => $this->schemaSession['id'],
            'shift_id' => $this->schemaSession['shift']->id, 'business_period_id' => $this->schemaSession['shift']->business_period_id,
            'cashier_id' => $this->actor->id, 'created_by' => $this->actor->id,
            'create_request_result_id' => $this->checkoutSchemaRequest('payments.payout-intents.create'),
            'beneficiary_kind' => 'CUSTOMER', 'beneficiary_key' => $this->customer->id, 'delivery_reference' => 'Same verified recipient',
            'amount' => '100000', 'created_obligation_version_before' => 1, 'created_obligation_version_after' => 2,
            'created_reserved_before' => '0', 'created_reserved_after' => '100000', ...$values]);
    }

    /** @param array<string,mixed> $values */
    protected function payout(string $intent, array $values = []): string
    {
        $row = DB::table('refund_payout_intents')->where('id', $intent)->firstOrFail();

        return $this->row('refund_payouts', ['code' => 'PO-'.Str::uuid(), 'obligation_id' => $row->obligation_id,
            'payout_intent_id' => $intent, 'site_id' => $row->site_id, 'cash_session_id' => $row->cash_session_id,
            'shift_id' => $row->shift_id, 'business_period_id' => $row->business_period_id, 'cashier_id' => $row->cashier_id,
            'request_result_id' => $this->checkoutSchemaRequest('payments.refund-payouts.post'), 'method' => 'CASH',
            'cash_event_type' => 'REFUND_PAYOUT', 'beneficiary_kind' => $row->beneficiary_kind, 'beneficiary_key' => $row->beneficiary_key,
            'recipient_reference' => $row->recipient_reference, 'delivery_reference' => $row->delivery_reference,
            'intent_amount' => $row->amount, 'amount' => '60000', 'cash_signed_amount' => '-60000',
            'paid_before' => '0', 'paid_after' => '60000', 'remaining_before' => '100000', 'remaining_after' => '40000',
            'reserved_before' => '100000', 'reserved_after' => '0', 'obligation_version_before' => 2, 'obligation_version_after' => 3,
            'cash_balance_before' => '100000', 'cash_balance_after' => '40000', 'cash_version_before' => 1, 'cash_version_after' => 2,
            'cash_sequence_before' => 1, 'cash_sequence_after' => 2, 'remainder_not_delivered' => true,
            'remainder_reason' => 'Verified remaining 40000 has not been handed over', 'paid_at' => $this->stamp, ...$values]);
    }
}
