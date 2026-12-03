<?php

declare(strict_types=1);

namespace Tests\Feature\Payments\Corrections;

use App\Models\Customer;
use App\Support\Database\TestDatabaseGuard;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\Feature\Payments\Checkout\CheckoutSchemaFixtures;
use Tests\Support\TestSandboxLease;
use Tests\Support\TestSchemaLifecycle;
use Tests\Support\UsesCommittedTransferDatabase;

/** Physical source graphs only. These fixtures do not claim public correction approval acceptance. */
abstract class CorrectionSchemaTestCase extends TestCase
{
    use CheckoutSchemaFixtures, DatabaseMigrations, UsesCommittedTransferDatabase {
        UsesCommittedTransferDatabase::runDatabaseMigrations insteadof DatabaseMigrations;
    }

    protected const MIGRATION = '2026_12_03_020000_create_settlement_corrections_tables';

    /** @var array<string,string>|null */
    protected ?array $correctionSource = null;

    protected function setUp(): void
    {
        parent::setUp();
        $this->checkoutSchemaFixture();
    }

    protected function assertDdlOwner(): void
    {
        app(TestDatabaseGuard::class)->assertSafe();
        TestSandboxLease::verifyOwned(DB::connection());
        TestSchemaLifecycle::assertOutsideTransaction(DB::connection());
    }

    /** @return array<string,string> */
    protected function correctionSource(bool $root = true): array
    {
        if ($this->correctionSource === null) {
            $receipt = $this->checkoutSchemaReceipt(['kind' => 'DEBT_COLLECTION', 'sale_kind_context' => 'NONE', 'sale_id' => null,
                'debt_after' => '600000', 'account_version_after' => 3]);
            $component = $this->checkoutSchemaComponent($receipt, 'DEBT_COLLECTION');
            $entry = $this->checkoutSchemaDebtEntry($receipt);
            $event = $this->checkoutSchemaCashEvent($receipt);
            DB::table('payment_receipts')->where('id', $receipt)->update(['status' => 'POSTED', 'cash_event_id' => $event, 'debt_entry_id' => $entry]);
            DB::table('customer_site_accounts')->where('id', $this->schemaAccount)->update(['balance' => '600000', 'version' => 3, 'last_sequence' => 2]);
            DB::table('cash_sessions')->where('id', $this->schemaSession['id'])->update(['posted_balance' => '400000', 'last_sequence' => 2, 'version' => 2]);
            $this->correctionSource = ['receipt' => $receipt, 'component' => $component, 'entry' => $entry, 'event' => $event];
        }
        if ($root && ! DB::table('settlement_correction_roots')->where('id', $this->correctionSource['receipt'])->exists()) {
            $this->row('settlement_correction_roots', ['id' => $this->correctionSource['receipt'], 'receipt_id' => $this->correctionSource['receipt'],
                'site_id' => $this->site->id, 'manifest_fingerprint' => hash('sha256', 'physical-base-manifest')]);
            $this->row('settlement_correction_segments', ['id' => $this->correctionSource['component'], 'root_id' => $this->correctionSource['receipt'],
                'receipt_id' => $this->correctionSource['receipt'], 'site_id' => $this->site->id, 'revision' => 1, 'line_no' => 1,
                'origin_segment_id' => $this->correctionSource['component'], 'receipt_component_id' => $this->correctionSource['component'],
                'kind' => 'DEBT_COLLECTION', 'status' => 'POSTED', 'amount' => '400000', 'customer_id' => $this->customer->id,
                'account_id' => $this->schemaAccount, 'beneficiary_kind' => 'CUSTOMER', 'beneficiary_key' => $this->customer->id]);
        }

        return $this->correctionSource;
    }

    /** @param array<string,mixed> $values */
    protected function pending(array $values = []): string
    {
        $source = $this->correctionSource();

        return $this->row('settlement_corrections', ['code' => 'SC-'.Str::uuid(), 'root_id' => $source['receipt'], 'receipt_id' => $source['receipt'],
            'site_id' => $this->site->id, 'kind' => 'AMOUNT', 'receipt_kind' => 'DEBT_COLLECTION', 'source_version' => 1,
            'original_shift_id' => $this->schemaSession['shift']->id, 'origin_period_id' => $this->schemaSession['shift']->business_period_id,
            'original_cash_session_id' => $this->schemaSession['id'], 'expected_shift_id' => $this->schemaSession['shift']->id,
            'normalized_requested_changes' => json_encode(['schema_version' => 1, 'amount_tendered' => '300000', 'historical_change' => '0'], JSON_THROW_ON_ERROR),
            'before_manifest' => json_encode(['schema_version' => 1], JSON_THROW_ON_ERROR), 'before_fingerprint' => hash('sha256', 'physical-base-manifest'),
            'requested_by' => $this->actor->id, 'requested_at' => $this->stamp, 'request_reason' => 'Verified historical count evidence',
            'evidence_refs' => '[]', 'create_request_result_id' => $this->checkoutSchemaRequest('payments.settlement-corrections.create'), ...$values]);
    }

    /** @param array<string,mixed> $values
     * @return array<string,mixed>
     */
    protected function stageValues(array $values = []): array
    {
        return ['status' => 'POSTING', 'result_source_version' => 2,
            'posting_shift_id' => $this->schemaSession['shift']->id, 'posting_period_id' => $this->schemaSession['shift']->business_period_id,
            'posting_cash_session_id' => $this->schemaSession['id'], 'approved_by' => $this->actor->id, 'approved_at' => $this->stamp,
            'approve_request_result_id' => $this->checkoutSchemaRequest('payments.settlement-corrections.approve'),
            'posting_manifest' => json_encode(['schema_version' => 1, 'current_debt' => '600000'], JSON_THROW_ON_ERROR),
            'after_manifest' => json_encode(['schema_version' => 1], JSON_THROW_ON_ERROR), 'preview_fingerprint' => hash('sha256', 'physical-approval'),
            'amount_tendered_before' => '400000', 'amount_tendered_after' => '300000', 'change_before' => '0', 'change_after' => '0',
            'retained_before' => '400000', 'retained_after' => '300000', 'current_sale_before' => '0', 'current_sale_after' => '0',
            'debt_collection_before' => '400000', 'debt_collection_after' => '300000', 'refund_before' => '0', 'refund_after' => '0',
            'paid_before' => '0', 'paid_after' => '0', 'credit_before' => '0', 'credit_after' => '0', 'sale_total' => null,
            'retained_delta' => '-100000', 'current_sale_delta' => '0', 'debt_collection_delta' => '-100000', 'refund_delta' => '0',
            'cash_delta' => '-100000', 'cash_projection_applied' => true, 'cash_effect_session_id' => $this->schemaSession['id'],
            'cash_version_before' => 2, 'cash_version_after' => 3, 'projection_before' => '400000', 'projection_after' => '300000', ...$values];
    }

    /** @param array<string,mixed> $values */
    protected function stage(string $correction, array $values = []): void
    {
        DB::table('settlement_corrections')->where('id', $correction)->update($this->stageValues($values));
    }

    /** @param array<string,mixed> $values */
    protected function effect(string $correction, array $values = []): string
    {
        $header = DB::table('settlement_corrections')->where('id', $correction)->firstOrFail();

        return $this->row('settlement_correction_account_effects', ['correction_id' => $correction, 'root_id' => $header->root_id,
            'receipt_id' => $header->receipt_id, 'account_id' => $this->schemaAccount, 'customer_id' => $this->customer->id,
            'site_id' => $this->site->id, 'posting_shift_id' => $header->posting_shift_id, 'posting_period_id' => $header->posting_period_id,
            'line_no' => 1, 'kind' => 'AMOUNT_NET', 'signed_amount' => '100000', 'balance_before' => '600000', 'balance_after' => '700000',
            'version_before' => 3, 'version_after' => 4, 'sequence_before' => 2, 'sequence_after' => 3, ...$values]);
    }

    /** @param array<string,mixed> $values */
    protected function correctionEntry(string $effect, array $values = []): string
    {
        $source = DB::table('settlement_correction_account_effects')->where('id', $effect)->firstOrFail();

        return $this->row('receivable_entries', ['account_id' => $source->account_id, 'customer_id' => $source->customer_id,
            'site_id' => $source->site_id, 'sequence' => $source->sequence_after, 'entry_type' => 'CORRECTION',
            'signed_amount' => $source->signed_amount, 'balance_before' => $source->balance_before, 'balance_after' => $source->balance_after,
            'source_type' => 'SETTLEMENT_CORRECTION', 'source_id' => $source->correction_id, 'source_leg' => 'ACCOUNT_EFFECT:'.$source->line_no,
            'settlement_correction_id' => $source->correction_id, 'settlement_correction_effect_id' => $effect, 'correction_effect_no' => $source->line_no,
            'actor_id' => $this->actor->id, 'shift_id' => $source->posting_shift_id, 'business_period_id' => $source->posting_period_id,
            'posted_at' => $this->stamp, ...$values]);
    }

    /** @param array<string,mixed> $values */
    protected function segment(string $correction, array $values = []): string
    {
        $source = $this->correctionSource();
        $header = DB::table('settlement_corrections')->where('id', $correction)->firstOrFail();

        return $this->row('settlement_correction_segments', ['root_id' => $header->root_id, 'correction_id' => $correction,
            'receipt_id' => $header->receipt_id, 'site_id' => $header->site_id, 'revision' => $header->result_source_version, 'line_no' => 1,
            'parent_segment_id' => $source['component'], 'parent_revision' => 1, 'origin_segment_id' => $source['component'],
            'kind' => 'DEBT_COLLECTION', 'amount' => '300000', 'customer_id' => $this->customer->id, 'account_id' => $this->schemaAccount,
            'beneficiary_kind' => 'CUSTOMER', 'beneficiary_key' => $this->customer->id, ...$values]);
    }

    protected function marker(string $correction): string
    {
        $header = DB::table('settlement_corrections')->where('id', $correction)->firstOrFail();

        return $this->row('settlement_correction_postings', ['correction_id' => $correction, 'root_id' => $header->root_id,
            'receipt_id' => $header->receipt_id, 'site_id' => $header->site_id, 'source_version' => $header->source_version,
            'result_source_version' => $header->result_source_version, 'posted_at' => $this->stamp]);
    }

    protected function finalize(string $correction, bool $root = true): string
    {
        DB::table('settlement_corrections')->where('id', $correction)->update(['status' => 'POSTED', 'version' => 2, 'posted_at' => $this->stamp]);
        $marker = $this->marker($correction);
        if ($root) {
            $header = DB::table('settlement_corrections')->where('id', $correction)->firstOrFail();
            DB::table('settlement_correction_roots')->where('id', $header->root_id)->update(['source_version' => $header->result_source_version,
                'latest_correction_id' => $correction, 'manifest_fingerprint' => hash('sha256', $correction)]);
        }

        return $marker;
    }

    /** @return array<string,string> */
    protected function refundGraph(): array
    {
        $source = $this->correctionSource();
        $customer = Customer::factory()->create();
        $account = $this->account($customer);
        $this->opening($account, $this->batch(), '100000', true);
        $correction = $this->pending(['kind' => 'CUSTOMER']);
        $this->stage($correction, ['amount_tendered_after' => '400000', 'retained_after' => '400000', 'debt_collection_after' => '100000',
            'refund_after' => '300000', 'retained_delta' => '0', 'debt_collection_delta' => '-300000', 'refund_delta' => '300000', 'cash_delta' => '0',
            'cash_projection_applied' => false, 'cash_effect_session_id' => null, 'cash_version_before' => null, 'cash_version_after' => null,
            'projection_before' => null, 'projection_after' => null]);
        $restore = $this->effect($correction, ['kind' => 'CUSTOMER_RESTORE', 'signed_amount' => '400000', 'balance_after' => '1000000']);
        $apply = $this->effect($correction, ['line_no' => 2, 'kind' => 'CUSTOMER_APPLY', 'account_id' => $account, 'customer_id' => $customer->id,
            'signed_amount' => '-100000', 'balance_before' => '100000', 'balance_after' => '0', 'version_before' => 2, 'version_after' => 3,
            'sequence_before' => 1, 'sequence_after' => 2]);
        foreach ([$restore, $apply] as $effect) {
            $entry = $this->correctionEntry($effect);
            DB::table('settlement_correction_account_effects')->where('id', $effect)->update(['entry_id' => $entry]);
        }
        $debt = $this->segment($correction, ['amount' => '100000', 'customer_id' => $customer->id, 'account_id' => $account,
            'beneficiary_key' => $customer->id, 'status' => 'POSTED']);
        $segment = $this->segment($correction, ['line_no' => 2, 'kind' => 'REFUND_PAYABLE', 'amount' => '300000',
            'customer_id' => $customer->id, 'account_id' => null, 'beneficiary_key' => $customer->id]);
        $refund = $this->row('correction_refund_sources', ['correction_id' => $correction, 'root_id' => $source['receipt'],
            'receipt_id' => $source['receipt'], 'site_id' => $this->site->id, 'segment_id' => $segment, 'customer_id' => $customer->id,
            'beneficiary_kind' => 'CUSTOMER', 'beneficiary_key' => $customer->id, 'amount' => '300000']);
        $header = DB::table('settlement_corrections')->where('id', $correction)->firstOrFail();
        $obligation = $this->row('refund_obligations', ['source_id' => $correction, 'correction_refund_source_id' => $refund,
            ...(Schema::hasColumn('refund_obligations', 'settlement_correction_id') ? ['settlement_correction_id' => $correction] : []),
            'site_id' => $this->site->id, 'receipt_kind' => 'DEBT_COLLECTION', 'customer_id' => $customer->id,
            'beneficiary_kind' => 'CUSTOMER', 'beneficiary_key' => $customer->id, 'approved_amount' => '300000', 'remaining_amount' => '300000',
            'approved_by' => $this->actor->id, 'approved_at' => $this->stamp, 'request_result_id' => $header->approve_request_result_id]);
        DB::table('settlement_correction_segments')->where('id', $segment)->update(['correction_refund_source_id' => $refund, 'status' => 'POSTED']);
        $marker = $this->finalize($correction);

        return ['correction' => $correction, 'restore' => $restore, 'apply' => $apply, 'debt_segment' => $debt, 'refund_segment' => $segment,
            'refund' => $refund, 'obligation' => $obligation, 'customer' => $customer->id, 'account' => $account, 'marker' => $marker];
    }
}
