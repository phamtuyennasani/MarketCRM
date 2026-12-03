<?php

declare(strict_types=1);

namespace Tests\Feature\Payments\CashClose;

use App\Models\CashCount;
use App\Models\CashFundMovement;
use App\Models\CashHandover;
use App\Models\CashHandoverLine;
use App\Models\CashHandoverReceipt;
use App\Models\CashHandoverResolution;
use App\Models\Shift;
use App\Models\ShiftCloseSnapshot;
use App\Models\Site;
use App\Models\StockCount;
use App\Support\Backup\DatabaseSnapshot;
use App\Support\Errors\DomainError;
use Closure;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

final class SchemaTest extends CashCloseSchemaTestCase
{
    public function test_clean_native_schema_accepts_a_paired_count_without_generated_fk_targets(): void
    {
        foreach (['cash_counts', 'cash_handovers', 'cash_handover_lines', 'cash_handover_receipts', 'cash_handover_resolutions', 'cash_fund_movements'] as $table) {
            $this->assertTrue(Schema::hasTable($table));
        }
        $this->cashCount();
        $this->movement();
        $this->assertSame(1, (int) DB::selectOne('SELECT @@foreign_key_checks AS enabled')->enabled);
        $generated = DB::selectOne("SELECT COUNT(*) AS total FROM information_schema.key_column_usage k JOIN information_schema.columns c
            ON c.table_schema=k.referenced_table_schema AND c.table_name=k.referenced_table_name AND c.column_name=k.referenced_column_name
            WHERE k.table_schema=DATABASE() AND LEFT(k.constraint_name,6)='m11_fk' AND c.extra LIKE '%GENERATED%'");
        $this->assertSame(0, (int) $generated->total);
        $integrity = (new DatabaseSnapshot)->integrity(DB::connection()->getPdo());
        $this->assertSame(0, $integrity['orphans']);
        $this->assertSame(0, $integrity['check_violations']);
    }

    public function test_count_inputs_and_variance_approval_cannot_be_null_bypassed(): void
    {
        $id = $this->cashCount();
        foreach ([['counted_amount' => '90000'], ['difference_amount' => '-10000'], ['source_manifest' => '[]'],
            ['cutoff_cash_version' => 0], ['cutoff_sequence' => 0], ['current_manifest' => '[]'], ['code' => ' ']] as $values) {
            $this->reject(fn () => DB::table('cash_counts')->where('id', $id)->update($values), 3819);
        }
        foreach ([['counted_amount' => '90000', 'difference_amount' => '-10000'], ['approved_by' => null],
            ['approved_version' => null], ['approved_fingerprint' => null], ['approval_manifest' => null], ['approve_request_result_id' => null]] as $values) {
            $this->reject(fn () => DB::table('cash_counts')->where('id', $id)->update($this->countApproval($values)), 3819);
        }
        DB::table('cash_counts')->where('id', $id)->update($this->countApproval([
            'counted_amount' => '90000', 'difference_amount' => '-10000', 'reason' => 'Verified actual shortage']));
        $this->assertSame('-10000', DB::table('cash_counts')->where('id', $id)->value('difference_amount'));
        $this->assertSame(1, (int) DB::table('cash_sessions')->where('id', $this->schemaSession['id'])->value('version'));
    }

    public function test_one_live_cash_count_per_session_allows_a_new_count_only_after_cancellation(): void
    {
        $first = $this->cashCount();
        $stock = DB::table('cash_counts')->where('id', $first)->value('stock_count_id');
        DB::table('stock_counts')->where('id', $stock)->update(['status' => 'CANCELLED']);
        $this->reject(fn () => $this->cashCount(), 1062);
        DB::table('cash_counts')->where('id', $first)->update(['status' => 'CANCELLED', 'version' => 2,
            'cancelled_by' => $this->actor->id, 'cancelled_at' => $this->stamp, 'cancel_reason' => 'Restart physical count']);
        $second = $this->cashCount();
        $this->assertNotSame($first, $second);
        $this->assertSame(2, DB::table('cash_counts')->count());
    }

    public function test_count_and_handover_require_the_exact_stock_cash_site_scope(): void
    {
        $id = $this->cashCount();
        $other = Site::factory()->create();
        $this->reject(fn () => DB::table('cash_counts')->where('id', $id)->update(['site_id' => $other->id]), 1452);
        $this->reject(fn () => DB::table('cash_counts')->where('id', $id)->update(['stock_count_id' => (string) Str::uuid()]), 1452);
        $shift = $this->schemaSession['shift'];
        $claim = $this->checkoutSchemaRequest();
        $this->reject(fn () => $this->row('cash_handovers', ['code' => 'H-'.Str::uuid(), 'site_id' => $this->site->id,
            'source_cash_count_id' => $id, 'source_cash_session_id' => $this->schemaSession['id'],
            'source_shift_id' => $shift->id, 'source_period_id' => $shift->business_period_id,
            'counted_amount' => '100000', 'created_by' => $this->actor->id, 'create_request_result_id' => $claim,
            'current_request_result_id' => $claim, 'current_manifest' => '{}']), 1452);
    }

    public function test_posted_count_requires_approved_facts_close_claim_and_the_matching_stock_snapshot(): void
    {
        $id = $this->cashCount();
        DB::table('cash_counts')->where('id', $id)->update($this->countApproval());
        $this->reject(fn () => DB::table('cash_counts')->where('id', $id)->update(['status' => 'POSTING']), 3819);
        $this->reject(fn () => DB::table('cash_counts')->where('id', $id)->update(['status' => 'POSTED', 'version' => 4,
            'close_request_result_id' => $this->checkoutSchemaRequest(), 'posted_by' => $this->actor->id, 'posted_at' => $this->stamp]), 3819);
        $otherShift = Shift::factory()->closed()->create(['site_id' => $this->site->id]);
        $stock = StockCount::factory()->posted()->create(['site_id' => $this->site->id, 'shift_id' => $otherShift->id,
            'business_period_id' => $otherShift->business_period_id]);
        $snapshot = ShiftCloseSnapshot::factory()->create(['stock_count_id' => $stock->id]);
        $this->reject(fn () => DB::table('cash_counts')->where('id', $id)->update(['status' => 'POSTED', 'version' => 4,
            'close_request_result_id' => $this->checkoutSchemaRequest(), 'posted_by' => $this->actor->id,
            'posted_at' => $this->stamp, 'shift_close_snapshot_id' => $snapshot->id]), 1452);
    }

    public function test_retained_child_parent_must_be_root_retained_in_the_same_handover(): void
    {
        $header = $this->handover();
        $parent = $this->handoverLine($header, ['destination_type' => 'RETAINED', 'recipient_id' => $this->actor->id, 'status' => 'RETAINED']);
        $child = $this->handoverLine($header, ['line_no' => 2, 'line_depth' => 1, 'parent_line_id' => $parent,
            'parent_line_depth' => 0, 'parent_destination_type' => 'RETAINED']);
        $this->assertSame($parent, DB::table('cash_handover_lines')->where('id', $child)->value('parent_line_id'));
        foreach ([['parent_line_depth' => null], ['line_depth' => 2], ['parent_line_id' => $child], ['parent_destination_type' => null]] as $values) {
            $this->reject(fn () => DB::table('cash_handover_lines')->where('id', $child)->update($values), 3819);
        }
        $ordinary = $this->handoverLine($header, ['line_no' => 3]);
        $this->reject(fn () => DB::table('cash_handover_lines')->where('id', $child)->update(['parent_line_id' => $ordinary]), 1452);
    }

    public function test_handover_projection_equation_and_status_cannot_forge_full_acceptance(): void
    {
        $line = $this->handoverLine($this->handover());
        foreach ([['accepted_amount' => '100001'], ['documented_amount' => '-1'], ['outstanding_amount' => '0'],
            ['status' => 'ACCEPTED'], ['amount_sent' => '0']] as $values) {
            $this->reject(fn () => DB::table('cash_handover_lines')->where('id', $line)->update($values), 3819);
        }
        DB::table('cash_handover_lines')->where('id', $line)->update(['accepted_amount' => '40000', 'outstanding_amount' => '60000', 'status' => 'PARTIALLY_ACCEPTED']);
        $this->assertSame('60000', DB::table('cash_handover_lines')->where('id', $line)->value('outstanding_amount'));
    }

    public function test_only_actual_next_shift_receipt_can_form_a_typed_source_with_exact_money_parties_and_claim(): void
    {
        $receipt = $this->handoverReceipt($this->handoverLine($this->handover()));
        foreach ([['handover_receipt_id' => null], ['handover_destination_type' => null], ['handover_destination_type' => 'MANAGER'], ['request_result_id' => null]] as $values) {
            $this->reject(fn () => $this->handoverCashSource($receipt, $values), 3819);
        }
        $this->reject(fn () => $this->handoverCashSource($receipt, ['confirmed_amount' => '40001']), 1452);
        $this->reject(fn () => $this->handoverCashSource($receipt, ['request_result_id' => $this->checkoutSchemaRequest()]), 1452);
        $source = $this->handoverCashSource($receipt);
        DB::table('cash_handover_receipts')->where('id', $receipt)->update(['status' => 'POSTED', 'cash_source_id' => $source]);
        $this->assertSame('40000', DB::table('cash_sources')->where('id', $source)->value('confirmed_amount'));
        $this->reject(fn () => $this->handoverCashSource($receipt), 1062);
        $session = $this->schemaCashSession();
        $this->useSource($session, $source, '40000');
        $this->reject(fn () => $this->useSource($session, $source, '40000', 'FUNDING'), 1062);
    }

    public function test_manager_receipt_is_actual_custody_without_an_eligible_site_source(): void
    {
        $line = $this->handoverLine($this->handover(), ['destination_type' => 'MANAGER']);
        $receipt = $this->handoverReceipt($line);
        $this->reject(fn () => $this->handoverCashSource($receipt), 1452);
        DB::table('cash_handover_receipts')->where('id', $receipt)->update(['status' => 'POSTED']);
        $this->assertNull(DB::table('cash_handover_receipts')->where('id', $receipt)->value('cash_source_id'));
        $this->assertSame(0, DB::table('cash_sources')->where('source_kind', 'HANDOVER_RECEIPT')->count());
    }

    public function test_same_keeper_requires_explicit_recount_and_no_zero_receipt_or_receiver_impersonation(): void
    {
        $line = $this->handoverLine($this->handover(), ['recipient_id' => $this->actor->id]);
        $this->reject(fn () => $this->handoverReceipt($line), 3819);
        $this->reject(fn () => $this->handoverReceipt($line, ['accepted_amount' => '0', 'same_keeper_recount' => true]), 3819);
        $receipt = $this->handoverReceipt($line, ['same_keeper_recount' => true]);
        $source = $this->handoverCashSource($receipt);
        DB::table('cash_handover_receipts')->where('id', $receipt)->update(['status' => 'POSTED', 'cash_source_id' => $source]);
        $this->assertSame($this->actor->id, DB::table('cash_handover_receipts')->where('id', $receipt)->value('confirmed_by'));
    }

    public function test_movement_pending_cannot_contain_actual_cash_or_null_bypass_partial_confirmation(): void
    {
        $id = $this->movement();
        $this->reject(fn () => DB::table('cash_fund_movements')->where('id', $id)->update(['actual_amount' => '1']), 3819);
        foreach ([['remainder_not_delivered' => false], ['remainder_not_delivered' => null], ['finalization_reason' => null],
            ['cash_version_before' => null], ['confirmed_by' => null], ['finalized_by' => $this->actor->id],
            ['actual_amount' => '100001'], ['cash_balance_after' => '60001'], ['finalization_manifest' => '[]']] as $values) {
            $this->reject(fn () => DB::table('cash_fund_movements')->where('id', $id)->update($this->movementActual($id, $values)), 3819);
        }
        DB::table('cash_fund_movements')->where('id', $id)->update($this->movementActual($id));
        $this->assertSame('POSTING', DB::table('cash_fund_movements')->where('id', $id)->value('status'));
    }

    public function test_actual_remittance_event_requires_exact_typed_source_amount_and_recipient_actor(): void
    {
        $id = $this->movement();
        DB::table('cash_fund_movements')->where('id', $id)->update($this->movementActual($id));
        $source = DB::table('cash_fund_movements')->where('id', $id)->firstOrFail();
        $event = ['cash_session_id' => $source->cash_session_id, 'site_id' => $source->site_id,
            'shift_id' => $source->shift_id, 'business_period_id' => $source->business_period_id,
            'sequence' => 2, 'event_type' => 'MID_SHIFT_REMITTANCE', 'source_type' => 'CASH_FUND_MOVEMENT',
            'source_id' => $id, 'cash_fund_movement_id' => $id, 'signed_amount' => '-40000',
            'actor_id' => $source->recipient_id, 'event_at' => $this->stamp, 'posted_at' => $this->stamp];
        $this->reject(fn () => $this->row('cash_events', [...$event, 'cash_fund_movement_id' => null]), 3819);
        $this->reject(fn () => $this->row('cash_events', [...$event, 'signed_amount' => '40000']), 3819);
        $this->reject(fn () => $this->row('cash_events', [...$event, 'signed_amount' => '-40001']), 1452);
        $this->reject(fn () => $this->row('cash_events', [...$event, 'actor_id' => $this->actor->id]), 1452);
        $eventId = $this->row('cash_events', $event);
        DB::table('cash_fund_movements')->where('id', $id)->update(['status' => 'POSTED', 'version' => 2, 'cash_event_id' => $eventId]);
        $this->assertSame('-40000', DB::table('cash_events')->where('id', $eventId)->value('signed_amount'));
        $this->reject(fn () => $this->row('cash_events', [...$event, 'sequence' => 3]), 1062);
    }

    public function test_cancellation_requires_explicit_nondelivery_and_has_no_cash_event(): void
    {
        $id = $this->movement();
        $cancel = ['status' => 'CANCELLED', 'version' => 2, 'finalized_by' => $this->actor->id, 'finalized_at' => $this->stamp,
            'cancelled_by' => $this->actor->id, 'finalize_request_result_id' => $this->checkoutSchemaRequest(),
            'finalization_manifest' => '{}', 'finalization_reason' => 'Confirmed no cash handed over'];
        $this->reject(fn () => DB::table('cash_fund_movements')->where('id', $id)->update($cancel), 3819);
        $this->reject(fn () => DB::table('cash_fund_movements')->where('id', $id)->update([...$cancel, 'confirmed_not_delivered' => false]), 3819);
        $events = DB::table('cash_events')->count();
        DB::table('cash_fund_movements')->where('id', $id)->update([...$cancel, 'confirmed_not_delivered' => true]);
        $this->assertSame($events, DB::table('cash_events')->count());
        $this->assertNull(DB::table('cash_fund_movements')->where('id', $id)->value('actual_amount'));
    }

    public function test_count_cutoff_and_posted_count_cannot_be_rewritten_through_models(): void
    {
        $id = $this->cashCount();
        $this->rejectModel(fn () => CashCount::query()->whereKey($id)->firstOrFail()->fill(['cutoff_sequence' => '2', 'version' => 2])->save(), 'FINANCIAL_HISTORY_IMMUTABLE');
        DB::table('stock_counts')->where('id', DB::table('cash_counts')->where('id', $id)->value('stock_count_id'))->update(['status' => 'CANCELLED']);
        DB::table('cash_counts')->where('id', $id)->update(['status' => 'CANCELLED', 'version' => 2,
            'cancelled_by' => $this->actor->id, 'cancelled_at' => $this->stamp, 'cancel_reason' => 'Restart']);
        $posted = $this->postedCashCount();
        $this->rejectModel(fn () => CashCount::query()->whereKey($posted)->firstOrFail()->fill(['counted_amount' => '99999'])->save(), 'CASH_COUNT_IMMUTABLE');
    }

    public function test_sent_handover_identity_and_line_amount_are_immutable(): void
    {
        $header = $this->handover();
        $line = $this->handoverLine($header);
        DB::table('cash_handovers')->where('id', $header)->update(['status' => 'SENT', 'version' => 2,
            'sent_by' => $this->actor->id, 'sent_at' => $this->stamp, 'sent_manifest' => '{}',
            'sent_fingerprint' => hash('sha256', 'physical-sent-plan'), 'send_request_result_id' => $this->checkoutSchemaRequest()]);
        $this->rejectModel(fn () => CashHandover::query()->whereKey($header)->firstOrFail()->fill(['version' => 3, 'counted_amount' => '1'])->save(), 'FINANCIAL_HISTORY_IMMUTABLE');
        $this->rejectModel(fn () => CashHandoverLine::query()->whereKey($line)->firstOrFail()->fill(['version' => 2, 'amount_sent' => '1'])->save(), 'FINANCIAL_HISTORY_IMMUTABLE');
        $this->rejectModel(fn () => CashHandoverLine::query()->whereKey($line)->firstOrFail()->fill(['status' => 'DISPUTED'])->save(), 'CASH_HANDOVER_LINE_VERSION_REQUIRED');
    }

    public function test_receipt_and_responsibility_documents_and_terminal_movement_are_immutable(): void
    {
        $header = $this->handover();
        $line = $this->handoverLine($header, ['destination_type' => 'MANAGER']);
        $receipt = $this->handoverReceipt($line);
        DB::table('cash_handover_receipts')->where('id', $receipt)->update(['status' => 'POSTED']);
        $this->rejectModel(fn () => CashHandoverReceipt::query()->whereKey($receipt)->firstOrFail()->fill(['accepted_amount' => '1'])->save(), 'CASH_HANDOVER_RECEIPT_IMMUTABLE');
        $r = DB::table('cash_handover_lines')->where('id', $line)->firstOrFail();
        $resolution = $this->row('cash_handover_resolutions', ['code' => 'HD-'.Str::uuid(), 'handover_id' => $header,
            'handover_line_id' => $line, 'site_id' => $r->site_id, 'source_cash_session_id' => $r->source_cash_session_id,
            'source_shift_id' => $r->source_shift_id, 'source_period_id' => $r->source_period_id, 'resolution_kind' => 'DISPUTE_ACK',
            'amount' => '0', 'responsible_user_id' => $this->actor->id, 'actor_id' => $r->recipient_id,
            'reason' => 'Not received', 'evidence_note' => 'Responsibility record', 'decided_at' => $this->stamp,
            'request_result_id' => $this->checkoutSchemaRequest(), 'resolution_manifest' => '{}']);
        $this->rejectModel(fn () => CashHandoverResolution::query()->whereKey($resolution)->firstOrFail()->fill(['amount' => '1'])->save(), 'CASH_HANDOVER_RESOLUTION_IMMUTABLE');
        $movement = $this->movement();
        $this->rejectModel(fn () => CashFundMovement::query()->whereKey($movement)->firstOrFail()->fill(['amount' => '1'])->save(), 'CASH_FUND_MOVEMENT_IMMUTABLE');
        $this->rejectModel(fn () => CashHandoverReceipt::query()->whereKey($receipt)->firstOrFail()->delete(), 'FINANCIAL_HISTORY_IMMUTABLE');
    }

    public function test_downgrade_refuses_draft_history_before_any_ddl(): void
    {
        $this->cashCount();
        $this->assertDdlOwner();
        $ddl = [];
        DB::listen(function (QueryExecuted $query) use (&$ddl): void {
            if (preg_match('/^\s*(ALTER|DROP|CREATE|RENAME|TRUNCATE)\b/i', $query->sql)) {
                $ddl[] = $query->sql;
            }
        });
        try {
            (require $this->m11Path())->down();
            $this->fail('Draft history must block down.');
        } catch (\RuntimeException $error) {
            $this->assertStringContainsString('Refuse M11 downgrade', $error->getMessage());
        }
        $this->assertSame([], $ddl);
        $this->assertTrue(Schema::hasTable('cash_counts'));
    }

    private function rejectModel(Closure $write, string $code): void
    {
        try {
            DB::transaction(function () use ($write): void {
                $write();
            });
            $this->fail('Financial model must reject the mutation.');
        } catch (DomainError $error) {
            $this->assertSame($code, $error->errorCode);
        }
    }
}
