<?php

declare(strict_types=1);

namespace Tests\Feature\Payments\Refunds;

use App\Models\RefundObligation;
use App\Models\RefundPayoutIntent;
use App\Models\ReturnFinancialResolution;
use App\Models\Site;
use App\Models\User;
use App\Support\Backup\DatabaseSnapshot;
use App\Support\Errors\DomainError;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

final class SchemaTest extends RefundSchemaTestCase
{
    public function test_native_fk_targets_regular_columns_and_return_graph_is_structurally_valid(): void
    {
        $this->assertSame('full', config('crm.schema_profile'));
        foreach (['return_financial_resolutions', 'refund_payout_intents', 'refund_payouts'] as $table) {
            $this->assertTrue(Schema::hasTable($table));
        }
        $this->approvedReturn();
        $this->assertSame(1, (int) DB::selectOne('SELECT @@foreign_key_checks AS enabled')->enabled);
        $generated = DB::selectOne("SELECT COUNT(*) AS total FROM information_schema.key_column_usage k JOIN information_schema.columns c
            ON c.table_schema=k.referenced_table_schema AND c.table_name=k.referenced_table_name AND c.column_name=k.referenced_column_name
            WHERE k.table_schema=DATABASE() AND k.constraint_name LIKE 'm10_fk%' AND c.extra LIKE '%GENERATED%'");
        $this->assertSame(0, (int) $generated->total);
        $integrity = (new DatabaseSnapshot)->integrity(DB::connection()->getPdo());
        $this->assertSame(0, $integrity['orphans']);
        $this->assertSame(0, $integrity['check_violations']);
    }

    public function test_pending_has_no_decision_and_return_void_links_are_exclusive_and_scoped(): void
    {
        $id = $this->resolution();
        $this->reject(fn () => DB::table('return_financial_resolutions')->where('id', $id)->update(['refund_amount' => '1']), 3819);
        foreach ([['sale_return_id' => null], ['source_id' => (string) Str::uuid()], ['source_kind' => 'VOID'],
            ['correction_type' => 'VOID'], ['source_manifest' => '[]'], ['source_version' => 0]] as $values) {
            $this->reject(fn () => DB::table('return_financial_resolutions')->where('id', $id)->update($values), 3819);
        }
        $other = Site::factory()->create();
        $this->reject(fn () => DB::table('return_financial_resolutions')->where('id', $id)->update(['site_id' => $other->id]), 1452);
        $source = DB::table('return_financial_resolutions')->where('id', $id)->value('sale_return_id');
        $this->assertSame('PENDING_REVIEW', DB::table('sale_returns')->where('id', $source)->value('financial_status'));
    }

    public function test_exact_confirmed_pairs_and_live_account_caps_cannot_be_null_bypassed(): void
    {
        $id = $this->resolution();
        foreach ([['refund_amount' => '50000', 'debt_cancel_amount' => '50000'], ['confirmed_paid_amount' => null],
            ['evidence_note' => '  '], ['approval_manifest' => '[]'], ['confirmed_remaining_paid_amount' => '50000']] as $values) {
            $this->reject(fn () => $this->stageResolution($id, $values), 3819);
        }
        $this->stageResolution($id);
        $this->reject(fn () => DB::table('return_financial_resolutions')->where('id', $id)->update(['status' => 'APPROVED_PENDING_PAYOUT', 'version' => 2, 'posted_at' => $this->stamp]), 3819);
    }

    public function test_return_obligation_rejects_untyped_generic_and_wrong_beneficiary_links(): void
    {
        $id = $this->resolution();
        $this->stageResolution($id);
        foreach ([['return_financial_resolution_id' => null], ['source_id' => (string) Str::uuid()],
            ['receipt_kind' => 'CHECKOUT'], ['correction_refund_source_id' => (string) Str::uuid()],
            ['settlement_correction_id' => (string) Str::uuid()]] as $values) {
            $this->reject(fn () => $this->returnObligation($id, $values), 3819);
        }
        $this->reject(fn () => $this->returnObligation($id, ['approved_amount' => '99999', 'remaining_amount' => '99999']), 1452);
        $this->reject(fn () => $this->returnObligation($id, ['request_result_id' => $this->checkoutSchemaRequest()]), 1452);
        $this->assertSame(0, DB::table('refund_obligations')->count());
    }

    public function test_partial_actual_requires_verified_undelivered_remainder_and_one_payout_per_intent(): void
    {
        $graph = $this->approvedReturn();
        $intent = $this->payoutIntent($graph['obligation']);
        $this->reject(fn () => $this->payout($intent, ['remainder_not_delivered' => false]), 3819);
        $this->reject(fn () => $this->payout($intent, ['remainder_reason' => null]), 3819);
        $this->reject(fn () => $this->payout($intent, ['amount' => '100001', 'cash_signed_amount' => '-100001']), 3819);
        $this->reject(fn () => $this->payout($intent, ['cashier_id' => $this->customer->id]), 1452);
        $id = $this->payout($intent);
        $this->reject(fn () => $this->payout($intent), 1062);
        $this->assertSame('60000', DB::table('refund_payouts')->where('id', $id)->value('amount'));
        $this->assertSame('0', DB::table('refund_payouts')->where('id', $id)->value('reserved_after'));
    }

    public function test_cancel_requires_confirmed_not_delivered_and_releases_no_posted_cash(): void
    {
        $graph = $this->approvedReturn();
        $intent = $this->payoutIntent($graph['obligation']);
        $terminal = ['status' => 'CANCELLED', 'version' => 2, 'finalized_by' => $this->actor->id, 'cancelled_by' => $this->actor->id,
            'finalize_request_result_id' => $this->checkoutSchemaRequest(), 'finalized_at' => $this->stamp,
            'finalized_obligation_version_before' => 2, 'finalized_obligation_version_after' => 3,
            'finalized_reserved_before' => '100000', 'finalized_reserved_after' => '0', 'finalization_reason' => 'Verified not handed over'];
        $this->reject(fn () => DB::table('refund_payout_intents')->where('id', $intent)->update($terminal), 3819);
        $this->reject(fn () => DB::table('refund_payout_intents')->where('id', $intent)->update([...$terminal, 'confirmed_not_delivered' => false]), 3819);
        $before = DB::table('cash_events')->count();
        DB::table('refund_payout_intents')->where('id', $intent)->update([...$terminal, 'confirmed_not_delivered' => true]);
        $this->assertSame($before, DB::table('cash_events')->count());
        $this->assertSame(0, DB::table('refund_payouts')->count());
    }

    public function test_models_prevent_source_rewrite_reopen_and_unversioned_obligation_change(): void
    {
        $graph = $this->approvedReturn();
        $this->expectException(DomainError::class);
        DB::transaction(function () use ($graph): void {
            ReturnFinancialResolution::query()->findOrFail($graph['resolution'])->fill(['status' => 'SETTLED'])->save();
        });
    }

    public function test_approval_model_cannot_restate_the_registered_source_value(): void
    {
        $id = $this->resolution();
        $this->expectException(DomainError::class);
        DB::transaction(function () use ($id): void {
            ReturnFinancialResolution::query()->findOrFail($id)->fill([
                ...$this->approvalValues(['return_value' => '90000', 'refund_amount' => '90000', 'confirmed_paid_amount' => '90000']),
                'approval_manifest' => (object) [], 'normalized_approval' => (object) [], 'evidence_refs' => [],
            ])->save();
        });
    }

    public function test_obligation_model_requires_one_projection_version_step(): void
    {
        $graph = $this->approvedReturn();
        $this->expectException(DomainError::class);
        DB::transaction(function () use ($graph): void {
            RefundObligation::query()->findOrFail($graph['obligation'])->fill(['reserved_amount' => '10000'])->save();
        });
    }

    public function test_pending_intent_cannot_change_cash_amount_owner_or_recipient_via_model(): void
    {
        $graph = $this->approvedReturn();
        $id = $this->payoutIntent($graph['obligation']);
        $this->expectException(DomainError::class);
        DB::transaction(fn () => RefundPayoutIntent::query()->findOrFail($id)->fill(['amount' => '90000'])->save());
    }

    public function test_downgrade_refuses_pending_history_before_any_ddl(): void
    {
        $this->resolution();
        $this->assertDdlOwner();
        $ddl = [];
        DB::listen(function (QueryExecuted $query) use (&$ddl): void {
            if (preg_match('/^\s*(ALTER|DROP|CREATE|RENAME|TRUNCATE)\b/i', $query->sql)) {
                $ddl[] = $query->sql;
            }
        });
        try {
            (require $this->m10Path())->down();
            $this->fail('History must block down.');
        } catch (\RuntimeException $error) {
            $this->assertStringContainsString('Refuse M10 downgrade', $error->getMessage());
        }
        $this->assertSame([], $ddl);
        $this->assertTrue(Schema::hasTable('refund_payout_intents'));
    }

    public function test_legitimate_zero_value_settles_without_debt_entry_or_obligation_at_counter_limits(): void
    {
        $id = $this->resolution(['return_value' => '0']);
        DB::table('customer_site_accounts')->where('id', $this->schemaAccount)->update(['version' => 4294967295, 'last_sequence' => '18446744073709551615']);
        $this->stageResolution($id, ['confirmed_paid_amount' => '0', 'refund_amount' => '0', 'beneficiary_kind' => null, 'beneficiary_key' => null]);
        DB::table('return_financial_resolutions')->where('id', $id)->update(['status' => 'SETTLED', 'version' => 2, 'posted_at' => $this->stamp]);
        $this->assertSame(0, DB::table('refund_obligations')->count());
        $this->assertSame(0, DB::table('receivable_entries')->where('entry_type', 'RETURN_DEBT_CANCEL')->count());
        $this->assertSame(4294967295, (int) DB::table('customer_site_accounts')->where('id', $this->schemaAccount)->value('version'));
    }

    public function test_typed_payout_cash_event_rejects_null_source_wrong_amount_and_wrong_actor(): void
    {
        $graph = $this->approvedReturn();
        $intent = $this->payoutIntent($graph['obligation']);
        $payout = $this->payout($intent);
        $event = ['cash_session_id' => $this->schemaSession['id'], 'site_id' => $this->site->id,
            'shift_id' => $this->schemaSession['shift']->id, 'business_period_id' => $this->schemaSession['shift']->business_period_id,
            'sequence' => 2, 'event_type' => 'REFUND_PAYOUT', 'source_type' => 'REFUND_PAYOUT', 'source_id' => $payout,
            'refund_payout_id' => $payout, 'signed_amount' => '-60000', 'actor_id' => $this->actor->id,
            'event_at' => $this->stamp, 'posted_at' => $this->stamp];
        $this->reject(fn () => $this->row('cash_events', [...$event, 'refund_payout_id' => null]), 3819);
        $this->reject(fn () => $this->row('cash_events', [...$event, 'source_id' => (string) Str::uuid()]), 3819);
        $this->reject(fn () => $this->row('cash_events', [...$event, 'signed_amount' => '-60001']), 1452);
        $id = $this->row('cash_events', $event);
        DB::table('refund_payouts')->where('id', $payout)->update(['cash_event_id' => $id, 'status' => 'POSTED', 'posted_at' => $this->stamp]);
        $this->assertSame($payout, DB::table('cash_events')->where('id', $id)->value('refund_payout_id'));
        $this->assertSame('-60000', DB::table('cash_events')->where('id', $id)->value('signed_amount'));
    }

    /** @return array<string,mixed> */
    private function debtApprovalValues(): array
    {
        return ['confirmed_remaining_paid_amount' => '0', 'confirmed_remaining_unpaid_amount' => '400000',
            'confirmed_paid_amount' => '0', 'confirmed_unpaid_amount' => '100000', 'refund_amount' => '0', 'debt_cancel_amount' => '100000',
            'beneficiary_kind' => null, 'beneficiary_key' => null, 'debt_signed_amount' => '-100000',
            'account_balance_before' => '1000000', 'account_balance_after' => '900000', 'account_version_before' => 2,
            'account_version_after' => 3, 'account_sequence_before' => 1, 'account_sequence_after' => 2,
            'opening_receivable_id' => DB::table('opening_receivables')->where('account_id', $this->schemaAccount)->value('id'),
            'legacy_opening_amount' => '1000000', 'legacy_sale_unpaid_cap' => '400000', 'legacy_prior_sale_debt_cancel' => '0',
            'legacy_prior_opening_debt_cancel' => '0', 'legacy_evidence_note' => 'Verified source sale is within the exact original opening'];
    }

    public function test_return_debt_cancel_requires_exact_typed_scope_signed_amount_and_approver(): void
    {
        $id = $this->resolution();
        $this->stageResolution($id, $this->debtApprovalValues());
        $entry = ['account_id' => $this->schemaAccount, 'customer_id' => $this->customer->id, 'site_id' => $this->site->id,
            'sequence' => 2, 'entry_type' => 'RETURN_DEBT_CANCEL', 'source_type' => 'RETURN_FINANCIAL_RESOLUTION',
            'source_id' => $id, 'source_leg' => 'RETURN_DEBT_CANCEL', 'return_financial_resolution_id' => $id,
            'signed_amount' => '-100000', 'balance_before' => '1000000', 'balance_after' => '900000',
            'actor_id' => $this->actor->id, 'shift_id' => $this->schemaSession['shift']->id,
            'business_period_id' => $this->schemaSession['shift']->business_period_id, 'posted_at' => $this->stamp];
        $this->reject(fn () => $this->row('receivable_entries', [...$entry, 'return_financial_resolution_id' => null]), 3819);
        $this->reject(fn () => $this->row('receivable_entries', [...$entry, 'source_leg' => 'ADJUSTMENT']), 3819);
        $this->reject(fn () => $this->row('receivable_entries', [...$entry, 'signed_amount' => '-100001', 'balance_after' => '899999']), 1452);
        $other = User::factory()->create();
        $this->reject(fn () => $this->row('receivable_entries', [...$entry, 'actor_id' => $other->id]), 1452);
        $debt = $this->row('receivable_entries', $entry);
        DB::table('return_financial_resolutions')->where('id', $id)->update(['status' => 'SETTLED', 'version' => 2,
            'posted_at' => $this->stamp, 'debt_entry_id' => $debt]);
        $this->assertSame(0, DB::table('refund_obligations')->count());
        $this->assertSame($id, DB::table('receivable_entries')->where('id', $debt)->value('return_financial_resolution_id'));
    }

    public function test_legacy_opening_and_per_sale_caps_are_both_required_and_never_clamped(): void
    {
        $id = $this->resolution();
        $valid = $this->debtApprovalValues();
        foreach ([['opening_receivable_id' => null], ['legacy_evidence_note' => null], ['legacy_sale_unpaid_cap' => '99999'],
            ['legacy_prior_opening_debt_cancel' => '900001'], ['account_balance_before' => '99999', 'account_balance_after' => '0']] as $values) {
            $this->reject(fn () => $this->stageResolution($id, [...$valid, ...$values]), 3819);
        }
        $this->assertSame('PENDING_REVIEW', DB::table('return_financial_resolutions')->where('id', $id)->value('status'));
        $this->assertSame(0, DB::table('receivable_entries')->where('entry_type', 'RETURN_DEBT_CANCEL')->count());
    }

    public function test_obligation_model_rejects_paid_rollback_even_when_sql_row_equations_still_balance(): void
    {
        $graph = $this->approvedReturn();
        DB::table('refund_obligations')->where('id', $graph['obligation'])->update(['paid_amount' => '60000', 'remaining_amount' => '40000', 'status' => 'PARTIALLY_PAID', 'version' => 3]);
        $this->expectException(DomainError::class);
        DB::transaction(fn () => RefundObligation::query()->findOrFail($graph['obligation'])->fill([
            'paid_amount' => '50000', 'remaining_amount' => '50000', 'version' => 4])->save());
    }
}
