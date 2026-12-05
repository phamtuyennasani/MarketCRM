<?php

declare(strict_types=1);

namespace Tests\Feature\Payments\Corrections;

use App\Models\CorrectionRefundSource;
use App\Models\Customer;
use App\Models\ReceivableEntry;
use App\Models\RefundObligation;
use App\Models\SettlementCorrection;
use App\Models\SettlementCorrectionAccountEffect;
use App\Models\SettlementCorrectionPosting;
use App\Models\SettlementCorrectionRoot;
use App\Models\SettlementCorrectionSegment;
use App\Models\Site;
use App\Support\Backup\DatabaseSnapshot;
use App\Support\Errors\DomainError;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\Support\CashCloseSchemaCheckpoint;
use Tests\Support\DebtFirstSchemaCheckpoint;
use Tests\Support\TestSchemaLifecycle;

final class SchemaTest extends CorrectionSchemaTestCase
{
    public function test_clean_schema_supports_regular_self_anchor_refund_entry_cycles_and_posted_only_tip(): void
    {
        $this->assertDdlOwner();
        // Full current schema: 26 core migrations and seven payments migrations.
        $this->assertSame(33, DB::table('migrations')->count());
        $graph = $this->refundGraph();
        $root = SettlementCorrectionRoot::query()->sole();
        $this->assertSame($this->correctionSource['receipt'], $root->id);
        $this->assertSame(2, $root->source_version);
        $this->assertSame($graph['correction'], $root->latest_correction_id);
        $this->assertSame('POSTED', SettlementCorrection::query()->whereKey($graph['correction'])->firstOrFail()->status);
        $this->assertSame('POSTED', SettlementCorrectionPosting::query()->sole()->correction_status);
        $this->assertSame($graph['refund_segment'], CorrectionRefundSource::query()->sole()->segment_id);
        $this->assertSame('300000', RefundObligation::query()->sole()->remaining_amount);
        $this->assertSame($graph['refund'], SettlementCorrectionSegment::query()->whereKey($graph['refund_segment'])->firstOrFail()->correction_refund_source_id);
        $this->assertSame(0, DB::table('settlement_correction_account_effects')->whereNull('entry_id')->count());
        $this->assertSame(1, (int) DB::selectOne('SELECT @@foreign_key_checks AS enabled')->enabled);
        $integrity = (new DatabaseSnapshot)->integrity(DB::connection()->getPdo());
        $this->assertGreaterThan(320, $integrity['foreign_keys_checked']);
        $this->assertGreaterThan(163, $integrity['checks_checked']);
        $this->assertSame(0, $integrity['orphans']);
        $this->assertSame(0, $integrity['check_violations']);
        $generated = DB::selectOne("SELECT COUNT(*) AS total FROM information_schema.key_column_usage k JOIN information_schema.columns c
            ON c.table_schema=k.referenced_table_schema AND c.table_name=k.referenced_table_name AND c.column_name=k.referenced_column_name
            WHERE k.table_schema=DATABASE() AND (k.constraint_name LIKE 'scorr_%' OR k.constraint_name LIKE 'sroot_%' OR k.constraint_name LIKE 'sseg_%'
            OR k.constraint_name LIKE 'sceff_%' OR k.constraint_name LIKE 'spost_%' OR k.constraint_name LIKE 'crfs_%' OR k.constraint_name LIKE 'robl_%'
            OR k.constraint_name='entries_correction_effect_fk') AND c.extra LIKE '%GENERATED%'");
        $this->assertSame(0, (int) $generated->total);
    }

    public function test_root_and_anchor_use_stable_ids_and_reject_wrong_receipt_site_or_origin(): void
    {
        $source = $this->correctionSource();
        $this->reject(fn () => DB::table('settlement_correction_roots')->where('id', $source['receipt'])->update(['receipt_id' => (string) Str::uuid()]), 3819);
        $this->reject(fn () => DB::table('settlement_correction_roots')->where('id', $source['receipt'])->update(['site_id' => Site::factory()->create()->id]), 1451);
        $this->reject(fn () => DB::table('settlement_correction_segments')->where('id', $source['component'])->update(['origin_segment_id' => (string) Str::uuid()]), 3819);
        $this->reject(fn () => DB::table('settlement_correction_segments')->where('id', $source['component'])->update(['receipt_component_id' => (string) Str::uuid()]), 3819);
        $this->reject(fn () => DB::table('settlement_correction_segments')->where('id', $source['component'])->update(['amount' => '0']), 3819);
        $this->assertSame($source['component'], SettlementCorrectionSegment::query()->sole()->origin_segment_id);
    }

    public function test_pending_request_cannot_have_financial_effects_or_bypass_source_customer_sale_scope(): void
    {
        $this->correctionSource();
        $this->reject(fn () => $this->pending(['retained_after' => '1']), 3819);
        $this->reject(fn () => $this->pending(['root_id' => (string) Str::uuid()]), 1452);
        $this->reject(fn () => $this->pending(['receipt_id' => (string) Str::uuid()]), 1452);
        $this->reject(fn () => $this->pending(['source_version' => 0]), 3819);
        $this->reject(fn () => $this->pending(['source_version' => 2]), 3819);
        foreach ([['normalized_requested_changes' => '[]'], ['before_manifest' => '[]'], ['evidence_refs' => '{}'],
            ['before_fingerprint' => str_repeat('z', 64)], ['request_reason' => '  '], ['status' => 'REJECTED']] as $values) {
            $this->reject(fn () => $this->pending($values), 3819);
        }
        $receipt = $this->checkoutSchemaReceipt();
        $sale = DB::table('payment_receipts')->where('id', $receipt)->value('sale_id');
        $this->row('settlement_correction_roots', ['id' => $receipt, 'receipt_id' => $receipt, 'site_id' => $this->site->id,
            'manifest_fingerprint' => hash('sha256', 'other-source')]);
        $this->reject(fn () => $this->pending(['root_id' => $receipt, 'receipt_id' => $receipt, 'receipt_kind' => 'CHECKOUT', 'sale_id' => $sale, 'kind' => 'CUSTOMER']), 3819);
        $this->reject(fn () => $this->pending(['root_id' => $receipt, 'receipt_id' => $receipt, 'receipt_kind' => 'CHECKOUT', 'sale_id' => null]), 3819);
        $this->reject(fn () => $this->pending(['original_cash_session_id' => (string) Str::uuid()]), 1452);
        $this->assertSame(0, DB::table('settlement_corrections')->count());
    }

    public function test_posted_marker_is_impossible_before_header_finalization_and_unique_for_each_source_revision(): void
    {
        $first = $this->pending();
        $second = $this->pending();
        $this->assertSame(2, DB::table('settlement_corrections')->where('status', 'PENDING_APPROVAL')->count());
        $this->stage($first);
        $this->stage($second);
        $this->reject(fn () => $this->marker($first), 1452);
        $this->reject(fn () => DB::table('settlement_correction_roots')->where('id', $this->correctionSource['receipt'])
            ->update(['source_version' => 2, 'latest_correction_id' => $first]), 1452);
        $this->finalize($first);
        $this->reject(fn () => $this->finalize($second), 1062);
        $this->assertSame($first, SettlementCorrectionRoot::query()->sole()->latest_correction_id);
        $this->assertSame('POSTING', SettlementCorrection::query()->whereKey($second)->firstOrFail()->status);
        $this->assertSame(1, DB::table('settlement_correction_postings')->count());
        $this->reject(fn () => $this->marker($first), 1062);
    }

    public function test_posting_source_requires_complete_manifests_money_equations_and_exact_cash_projection(): void
    {
        $correction = $this->pending();
        foreach ([['after_manifest' => null], ['posting_manifest' => null], ['result_source_version' => 3], ['debt_collection_after' => '299999'],
            ['retained_delta' => '0'], ['paid_before' => '1'], ['cash_version_after' => 2], ['projection_after' => '299999'],
            ['cash_effect_session_id' => null], ['cash_projection_applied' => false]] as $values) {
            $this->reject(fn () => DB::table('settlement_corrections')->where('id', $correction)->update($this->stageValues($values)), 3819);
        }
        $this->assertSame('PENDING_APPROVAL', DB::table('settlement_corrections')->where('id', $correction)->value('status'));
        $this->stage($correction);
        $this->assertSame('POSTING', DB::table('settlement_corrections')->where('id', $correction)->value('status'));
        $this->reject(fn () => DB::table('settlement_corrections')->where('id', $correction)->update(['status' => 'POSTED']), 3819);
    }

    public function test_closed_source_projection_can_be_omitted_but_zero_delta_must_never_bump_cash(): void
    {
        $correction = $this->pending();
        $this->stage($correction, ['cash_projection_applied' => false, 'cash_effect_session_id' => null,
            'cash_version_before' => null, 'cash_version_after' => null, 'projection_before' => null, 'projection_after' => null]);
        $this->assertFalse(SettlementCorrection::query()->whereKey($correction)->firstOrFail()->cash_projection_applied);
        $this->assertSame('-100000', SettlementCorrection::query()->whereKey($correction)->firstOrFail()->cash_delta);
        $this->assertSame('400000', DB::table('cash_sessions')->where('id', $this->schemaSession['id'])->value('posted_balance'));
        $this->assertSame('2', (string) DB::table('cash_sessions')->where('id', $this->schemaSession['id'])->value('last_sequence'));
        // Session state/readiness and whether this omission is legitimate are source-proof policy.
        $graph = $this->refundGraph();
        $this->reject(fn () => DB::table('settlement_corrections')->where('id', $graph['correction'])->update([
            'cash_projection_applied' => true, 'cash_effect_session_id' => $this->schemaSession['id'], 'cash_version_before' => 2,
            'cash_version_after' => 3, 'projection_before' => '400000', 'projection_after' => '400000']), 3819);
    }

    public function test_effects_require_nonzero_net_arithmetic_and_real_account_scope_and_counter_capacity(): void
    {
        $correction = $this->pending();
        $this->stage($correction);
        foreach ([['signed_amount' => '0', 'balance_after' => '600000'], ['balance_after' => '700001'], ['version_before' => 4294967295, 'version_after' => 4294967295],
            ['sequence_before' => '18446744073709551615', 'sequence_after' => '18446744073709551615'], ['kind' => 'CUSTOMER_APPLY']] as $values) {
            $this->reject(fn () => $this->effect($correction, $values), 3819);
        }
        $other = Customer::factory()->create();
        $this->reject(fn () => $this->effect($correction, ['customer_id' => $other->id]), 1452);
        $effect = $this->effect($correction);
        $this->reject(fn () => $this->effect($correction, ['line_no' => 2]), 1062);
        $this->reject(fn () => DB::table('settlement_correction_account_effects')->where('id', $effect)->update(['entry_id' => $this->correctionSource['entry']]), 1452);
    }

    public function test_typed_correction_entry_rejects_null_links_wrong_leg_reversal_and_cross_account(): void
    {
        $correction = $this->pending();
        $this->stage($correction);
        $effect = $this->effect($correction);
        foreach ([['settlement_correction_id' => null], ['settlement_correction_effect_id' => null], ['correction_effect_no' => null],
            ['source_leg' => 'ADJUSTMENT'], ['source_id' => (string) Str::uuid()], ['payment_receipt_id' => $this->correctionSource['receipt']],
            ['reversal_of_id' => $this->correctionSource['entry']]] as $values) {
            $this->reject(fn () => $this->correctionEntry($effect, $values), 3819);
        }
        $this->reject(fn () => $this->correctionEntry($effect, ['correction_effect_no' => 2, 'source_leg' => 'ACCOUNT_EFFECT:2']), 1452);
        $other = Customer::factory()->create();
        $otherAccount = $this->account($other);
        $this->reject(fn () => $this->correctionEntry($effect, ['account_id' => $otherAccount, 'customer_id' => $other->id]), 1452);
        $entry = $this->correctionEntry($effect);
        DB::table('settlement_correction_account_effects')->where('id', $effect)->update(['entry_id' => $entry]);
        $this->assertSame($effect, ReceivableEntry::query()->whereKey($entry)->firstOrFail()->settlement_correction_effect_id);
        $this->reject(fn () => DB::table('receivable_entries')->where('id', $this->correctionSource['entry'])
            ->update(['settlement_correction_id' => $correction]), 3819);
    }

    public function test_lineage_requires_real_origin_parent_revision_and_current_correction_scope(): void
    {
        $correction = $this->pending();
        $this->stage($correction);
        $this->reject(fn () => $this->segment($correction, ['parent_revision' => null]), 3819);
        $this->reject(fn () => $this->segment($correction, ['parent_revision' => 2]), 3819);
        $this->reject(fn () => $this->segment($correction, ['origin_revision' => 2]), 3819);
        $this->reject(fn () => $this->segment($correction, ['parent_segment_id' => (string) Str::uuid()]), 1452);
        $this->reject(fn () => $this->segment($correction, ['origin_segment_id' => (string) Str::uuid()]), 1452);
        $this->reject(fn () => $this->segment($correction, ['revision' => 3]), 1452);
        $this->reject(fn () => $this->segment($correction, ['correction_id' => null]), 3819);
        $this->reject(fn () => $this->segment($correction, ['customer_id' => null, 'beneficiary_kind' => 'REFERENCE',
            'beneficiary_key' => 'recipient', 'recipient_reference' => 'recipient']), 3819);
        $this->assertSame(1, DB::table('settlement_correction_segments')->count());
    }

    public function test_refund_beneficiary_cannot_use_nullable_customer_escape_and_obligation_is_not_a_payout(): void
    {
        $this->assertDdlOwner();
        $m10 = require database_path('migrations/payments/2026_12_03_030000_create_return_refund_tables.php');
        $debtFirstState = DebtFirstSchemaCheckpoint::removeEmpty();
        $this->assertNotNull($debtFirstState);
        $this->assertTrue($debtFirstState['column_present']);
        $this->assertCount(5, $debtFirstState['checks']);
        $cashCloseRecords = CashCloseSchemaCheckpoint::removeEmpty();
        $m10->down(); // Assert the immutable B15 checkpoint, before M10 permits real payout progression.
        TestSchemaLifecycle::invalidate();
        try {
            $graph = $this->refundGraph();
            foreach ([['customer_id' => null], ['beneficiary_key' => 'not-this-person'], ['paid_amount' => '1', 'remaining_amount' => '299999'],
                ['reserved_amount' => '1'], ['version' => 2], ['status' => 'SETTLED']] as $values) {
                $this->reject(fn () => DB::table('refund_obligations')->where('id', $graph['obligation'])->update($values), 3819);
            }
            $this->reject(fn () => DB::table('refund_obligations')->where('id', $graph['obligation'])->update([
                'customer_id' => null, 'beneficiary_kind' => 'REFERENCE', 'recipient_reference' => 'anonymous-reference', 'beneficiary_key' => 'anonymous-reference']), 1452);
            $this->reject(fn () => DB::table('refund_obligations')->where('id', $graph['obligation'])->update([
                'approved_amount' => '300001', 'remaining_amount' => '300001']), 1452);
            $this->reject(fn () => DB::table('refund_obligations')->where('id', $graph['obligation'])->update([
                'request_result_id' => $this->checkoutSchemaRequest('foreign-approval')]), 1452);
            $this->assertSame('0', RefundObligation::query()->sole()->paid_amount);
            $this->assertSame('300000', RefundObligation::query()->sole()->remaining_amount);
            $this->assertSame(0, DB::table('cash_events')->where('signed_amount', '<', 0)->count());
        } finally {
            $m10->up();
            CashCloseSchemaCheckpoint::restore($cashCloseRecords);
            DebtFirstSchemaCheckpoint::restore($debtFirstState);
            $this->assertSame($debtFirstState, DebtFirstSchemaCheckpoint::currentState());
            TestSchemaLifecycle::invalidate();
        }
    }

    public function test_later_full_revision_can_preserve_an_existing_refund_source_without_duplicate_obligation(): void
    {
        $graph = $this->refundGraph();
        $next = $this->pending(['source_version' => 2, 'previous_correction_id' => $graph['correction']]);
        $this->stage($next, ['result_source_version' => 3, 'amount_tendered_after' => '390000', 'retained_after' => '390000',
            'debt_collection_before' => '100000', 'debt_collection_after' => '90000', 'refund_before' => '300000', 'refund_after' => '300000',
            'retained_delta' => '-10000', 'debt_collection_delta' => '-10000', 'cash_delta' => '-10000', 'projection_after' => '390000']);
        $copied = $this->segment($next, ['line_no' => 2, 'parent_segment_id' => $graph['refund_segment'], 'parent_revision' => 2,
            'kind' => 'REFUND_PAYABLE', 'amount' => '300000', 'customer_id' => $graph['customer'], 'account_id' => null,
            'beneficiary_key' => $graph['customer'], 'correction_refund_source_id' => $graph['refund'], 'status' => 'POSTED']);
        $this->assertSame($graph['refund'], SettlementCorrectionSegment::query()->whereKey($copied)->firstOrFail()->correction_refund_source_id);
        $this->assertSame(1, DB::table('correction_refund_sources')->count());
        $this->assertSame(1, DB::table('refund_obligations')->count());
        $this->reject(fn () => DB::table('settlement_correction_segments')->where('id', $copied)->update(['amount' => '299999']), 1452);
    }

    public function test_models_require_outer_transaction_preserve_request_and_finalize_only_once(): void
    {
        $correction = $this->pending();
        $header = SettlementCorrection::query()->whereKey($correction)->firstOrFail();
        $stage = $this->stageValues();
        foreach (['posting_manifest', 'after_manifest'] as $key) {
            $stage[$key] = json_decode($stage[$key], true, flags: JSON_THROW_ON_ERROR);
        }
        try {
            $header->update($stage);
            $this->fail('Financial finalization requires the outer transaction.');
        } catch (DomainError $error) {
            $this->assertSame('FINANCIAL_TRANSACTION_REQUIRED', $error->errorCode);
        }
        foreach ([['request_reason' => 'rewritten'], ['before_manifest' => ['replacement' => true]], ['source_version' => 2]] as $changes) {
            try {
                DB::transaction(fn () => SettlementCorrection::query()->whereKey($correction)->firstOrFail()->update([...$stage, ...$changes]));
                $this->fail('Pending request basis must remain immutable.');
            } catch (DomainError $error) {
                $this->assertSame('FINANCIAL_HISTORY_IMMUTABLE', $error->errorCode);
            }
        }
        DB::transaction(fn () => SettlementCorrection::query()->whereKey($correction)->firstOrFail()->update($stage));
        DB::transaction(fn () => SettlementCorrection::query()->whereKey($correction)->firstOrFail()->update(['status' => 'POSTED', 'version' => 2, 'posted_at' => $this->stamp]));
        $this->marker($correction);
        DB::transaction(fn () => SettlementCorrectionRoot::query()->sole()->update(['source_version' => 2, 'latest_correction_id' => $correction,
            'manifest_fingerprint' => hash('sha256', $correction)]));
        $this->assertSame(2, SettlementCorrectionRoot::query()->sole()->source_version);
        $this->assertSame(2, SettlementCorrection::query()->whereKey($correction)->firstOrFail()->version);
    }

    public function test_finalized_new_models_and_typed_entry_cannot_be_mutated_or_deleted(): void
    {
        $graph = $this->refundGraph();
        $entry = SettlementCorrectionAccountEffect::query()->whereKey($graph['restore'])->firstOrFail()->entry_id;
        $models = [SettlementCorrection::query()->whereKey($graph['correction'])->firstOrFail(), SettlementCorrectionPosting::query()->whereKey($graph['marker'])->firstOrFail(),
            SettlementCorrectionSegment::query()->whereKey($graph['refund_segment'])->firstOrFail(), SettlementCorrectionAccountEffect::query()->whereKey($graph['restore'])->firstOrFail(),
            CorrectionRefundSource::query()->whereKey($graph['refund'])->firstOrFail(), RefundObligation::query()->whereKey($graph['obligation'])->firstOrFail(),
            ReceivableEntry::query()->whereKey($entry)->firstOrFail()];
        foreach ($models as $model) {
            foreach ([fn () => $model->update(['created_at' => '2026-01-01 00:00:00']), fn () => $model->delete()] as $mutation) {
                try {
                    DB::transaction($mutation);
                    $this->fail('Finalized financial history must be immutable.');
                } catch (DomainError $error) {
                    $this->assertContains($error->errorCode, ['FINANCIAL_HISTORY_IMMUTABLE', 'CORRECTION_STATE_INVALID']);
                }
            }
        }
    }

    public function test_model_staging_can_attach_the_real_entry_and_finalize_a_segment_but_never_rewrite_them(): void
    {
        $correction = $this->pending();
        $this->stage($correction);
        $effect = $this->effect($correction);
        $entry = $this->correctionEntry($effect);
        $segment = $this->segment($correction);
        DB::transaction(function () use ($effect, $entry, $segment): void {
            SettlementCorrectionAccountEffect::query()->whereKey($effect)->firstOrFail()->update(['entry_id' => $entry]);
            SettlementCorrectionSegment::query()->whereKey($segment)->firstOrFail()->update(['status' => 'POSTED']);
        });
        $this->assertSame($entry, SettlementCorrectionAccountEffect::query()->whereKey($effect)->firstOrFail()->entry_id);
        $this->assertSame('POSTED', SettlementCorrectionSegment::query()->whereKey($segment)->firstOrFail()->status);
        foreach ([fn () => SettlementCorrectionAccountEffect::query()->whereKey($effect)->firstOrFail()->update(['entry_id' => null]),
            fn () => SettlementCorrectionSegment::query()->whereKey($segment)->firstOrFail()->update(['status' => 'POSTING']),
            fn () => SettlementCorrectionRoot::query()->sole()->update(['manifest_fingerprint' => hash('sha256', 'unversioned')])] as $mutation) {
            try {
                DB::transaction($mutation);
                $this->fail('Staged links and the versioned root cannot be rewritten.');
            } catch (DomainError $error) {
                $this->assertContains($error->errorCode, ['FINANCIAL_HISTORY_IMMUTABLE', 'CORRECTION_SOURCE_VERSION_CONFLICT']);
            }
        }
        $this->assertSame($entry, SettlementCorrectionAccountEffect::query()->whereKey($effect)->firstOrFail()->entry_id);
        $this->assertSame('POSTED', SettlementCorrectionSegment::query()->whereKey($segment)->firstOrFail()->status);
        $this->assertSame(1, SettlementCorrectionRoot::query()->sole()->source_version);
    }

    public function test_lazy_root_alone_blocks_downgrade_before_any_ddl(): void
    {
        $this->correctionSource();
        $this->assertDowngradeBlocked();
    }

    public function test_pending_rejected_and_posted_history_cannot_be_silently_downgraded(): void
    {
        $pending = $this->pending();
        $this->assertDowngradeBlocked();
        DB::transaction(fn () => SettlementCorrection::query()->whereKey($pending)->firstOrFail()->update(['status' => 'REJECTED', 'version' => 2,
            'rejected_by' => $this->actor->id, 'rejected_at' => $this->stamp, 'rejection_reason' => 'Insufficient evidence',
            'reject_request_result_id' => $this->checkoutSchemaRequest('payments.settlement-corrections.reject')]));
        $this->assertDowngradeBlocked();
        $this->refundGraph();
        $this->assertDowngradeBlocked();
    }

    public function test_empty_b15_down_up_preserves_all_existing_m09_rows_and_restores_checks_without_residual_indexes(): void
    {
        $this->correctionSource(false);
        $this->assertDdlOwner();
        $before = DB::table('receivable_entries')->get()->map(fn ($row) => (array) $row)->all();
        $migration = require database_path('migrations/payments/'.self::MIGRATION.'.php');
        $m10 = require database_path('migrations/payments/2026_12_03_030000_create_return_refund_tables.php');
        $debtFirstState = DebtFirstSchemaCheckpoint::removeEmpty();
        $this->assertNotNull($debtFirstState);
        $this->assertTrue($debtFirstState['column_present']);
        $this->assertCount(5, $debtFirstState['checks']);
        $cashCloseRecords = CashCloseSchemaCheckpoint::removeEmpty();
        TestSchemaLifecycle::invalidate();
        try {
            $m10->down();
            $migration->down();
            $this->assertFalse(Schema::hasTable('settlement_corrections'));
            $this->assertFalse(Schema::hasColumn('receivable_entries', 'settlement_correction_id'));
            $this->assertSame(0, count(array_filter(DB::getSchemaBuilder()->getIndexes('receivable_entries'), fn ($index) => str_contains($index['name'], 'correction'))));
            $checks = DB::select("SELECT CHECK_CLAUSE FROM information_schema.check_constraints WHERE constraint_schema=DATABASE() AND constraint_name IN ('receivable_entries_values_check','receivable_entries_source_check')");
            $this->assertStringNotContainsString('settlement_correction', implode(' ', array_column($checks, 'CHECK_CLAUSE')));
            $this->assertStringNotContainsString("'CORRECTION'", implode(' ', array_column($checks, 'CHECK_CLAUSE')));
            $this->assertDdlOwner();
            $migration->up();
            $m10->up();
            $this->assertSame($before, DB::table('receivable_entries')->get()->map(fn ($row) => (array) $row)->all());
            $this->assertSame(0, DB::table('settlement_corrections')->count());
            $this->assertSame(1, DB::table('payment_receipts')->count());
        } finally {
            if (! Schema::hasTable('settlement_correction_roots')) {
                $migration->up();
            }
            if (! Schema::hasTable('return_financial_resolutions')) {
                $m10->up();
            }
            CashCloseSchemaCheckpoint::restore($cashCloseRecords);
            DebtFirstSchemaCheckpoint::restore($debtFirstState);
            $this->assertSame($debtFirstState, DebtFirstSchemaCheckpoint::currentState());
            TestSchemaLifecycle::invalidate();
        }
    }

    private function assertDowngradeBlocked(): void
    {
        $ddl = [];
        DB::listen(function (QueryExecuted $query) use (&$ddl): void {
            if (preg_match('/^\s*(ALTER|CREATE|DROP|TRUNCATE|RENAME)\b/i', $query->sql)) {
                $ddl[] = $query->sql;
            }
        });
        $this->assertDdlOwner();
        $migration = require database_path('migrations/payments/'.self::MIGRATION.'.php');
        try {
            $migration->down();
            $this->fail('Every B15 history/root row must block downgrade.');
        } catch (\RuntimeException $error) {
            $this->assertStringContainsString('Refuse B15 downgrade', $error->getMessage());
        }
        $this->assertSame([], $ddl);
    }
}
