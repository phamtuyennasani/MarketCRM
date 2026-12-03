<?php

declare(strict_types=1);

namespace Tests\Feature\Payments\CashClose;

use App\Models\ShiftCloseSnapshot;
use App\Models\StockCount;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Feature\Payments\Refunds\RefundSchemaTestCase;

/** Structural fixtures only, not evidence that a public count/handover action passed. */
abstract class CashCloseSchemaTestCase extends RefundSchemaTestCase
{
    protected const M11 = '2026_12_03_040000_create_cash_close_tables';

    protected function m11Path(): string
    {
        return database_path('migrations/payments/'.self::M11.'.php');
    }

    /**
     * @param array<string,mixed> $changes */
    protected function cashCount(array $changes = []): string
    {
        $shift = $this->schemaSession['shift'];
        $stock = StockCount::factory()->create(['site_id' => $this->site->id, 'shift_id' => $shift->id,
            'business_period_id' => $shift->business_period_id, 'created_by' => $this->actor->id]);
        $claim = $this->checkoutSchemaRequest('inventory.stock-count.begin');

        return $this->row('cash_counts', ['code' => 'CC-'.Str::uuid(), 'site_id' => $this->site->id,
            'cash_session_id' => $this->schemaSession['id'], 'shift_id' => $shift->id, 'business_period_id' => $shift->business_period_id,
            'stock_count_id' => $stock->id, 'cutoff_sequence' => 1, 'cutoff_cash_version' => 1, 'expected_amount' => '100000',
            'source_manifest' => '{}', 'receivable_manifest' => '[]', 'cutoff_fingerprint' => hash('sha256', 'physical-cash-cutoff'),
            'created_by' => $this->actor->id, 'started_at' => $this->stamp, 'cutoff_at' => $this->stamp,
            'begin_request_result_id' => $claim, 'current_request_result_id' => $claim, 'current_manifest' => '{}', ...$changes]);
    }

    /**
     * @param array<string,mixed> $changes
     * @return array<string,mixed> */
    protected function countApproval(array $changes = []): array
    {
        $claim = $this->checkoutSchemaRequest('cash.counts.approve');

        return ['status' => 'APPROVED', 'version' => 3, 'counted_amount' => '100000', 'difference_amount' => '0',
            'counted_by' => $this->actor->id, 'counted_at' => $this->stamp, 'submitted_by' => $this->actor->id, 'submitted_at' => $this->stamp,
            'approved_by' => $this->actor->id, 'approved_at' => $this->stamp, 'approved_version' => 3,
            'approved_fingerprint' => hash('sha256', 'physical-approved-count'), 'approval_manifest' => '{}',
            'approve_request_result_id' => $claim, 'current_request_result_id' => $claim, 'current_manifest' => '{}', ...$changes];
    }

    protected function postedCashCount(): string
    {
        // The inherited schema fixture captures its timestamp before Shift::factory runs.
        // Keep this structural close at a coherent instant, without weakening native checks.
        DB::table('shifts')->where('id', $this->schemaSession['shift']->id)->update(['opened_at' => $this->stamp]);
        $id = $this->cashCount();
        DB::table('cash_counts')->where('id', $id)->update($this->countApproval());
        $stockId = DB::table('cash_counts')->where('id', $id)->value('stock_count_id');
        DB::table('stock_counts')->where('id', $stockId)->update(['status' => 'POSTED', 'version' => 4,
            'approved_version' => 3, 'approved_by' => $this->actor->id, 'approved_at' => $this->stamp,
            'approved_fingerprint' => hash('sha256', 'physical-approved-stock'), 'posted_by' => $this->actor->id, 'posted_at' => $this->stamp]);
        $snapshot = ShiftCloseSnapshot::factory()->create(['stock_count_id' => $stockId, 'stock_count_version' => 3,
            'closed_by' => $this->actor->id]);
        $claim = $this->checkoutSchemaRequest('shifts.close');
        DB::table('cash_counts')->where('id', $id)->update(['status' => 'POSTING', 'close_request_result_id' => $claim]);
        DB::table('cash_counts')->where('id', $id)->update(['status' => 'POSTED', 'version' => 4,
            'posted_by' => $this->actor->id, 'posted_at' => $this->stamp, 'shift_close_snapshot_id' => $snapshot->id,
            'current_request_result_id' => $claim]);
        DB::table('cash_sessions')->where('id', $this->schemaSession['id'])->update(['state' => 'CLOSED',
            'closed_by' => $this->actor->id, 'closed_at' => $this->stamp]);
        DB::table('shifts')->where('id', $this->schemaSession['shift']->id)->update(['status' => 'CLOSED',
            'closed_by' => $this->actor->id, 'closed_at' => $this->stamp]);

        return $id;
    }

    /**
     * @param array<string,mixed> $changes */
    protected function handover(array $changes = []): string
    {
        $claim = $this->checkoutSchemaRequest('cash.handovers.create');
        $shift = $this->schemaSession['shift'];

        return $this->row('cash_handovers', ['code' => 'CH-'.Str::uuid(), 'site_id' => $this->site->id,
            'source_cash_count_id' => $this->postedCashCount(), 'source_cash_session_id' => $this->schemaSession['id'],
            'source_shift_id' => $shift->id, 'source_period_id' => $shift->business_period_id,
            'counted_amount' => '100000', 'created_by' => $this->actor->id, 'create_request_result_id' => $claim,
            'current_request_result_id' => $claim, 'current_manifest' => '{}', ...$changes]);
    }

    /**
     * @param array<string,mixed> $changes */
    protected function handoverLine(string $handover, array $changes = []): string
    {
        $parent = DB::table('cash_handovers')->where('id', $handover)->firstOrFail();
        $claim = $this->checkoutSchemaRequest('cash.handovers.send');
        $receiver = User::factory()->create();

        return $this->row('cash_handover_lines', ['handover_id' => $handover, 'site_id' => $this->site->id,
            'source_cash_session_id' => $parent->source_cash_session_id, 'source_shift_id' => $parent->source_shift_id,
            'source_period_id' => $parent->source_period_id, 'line_no' => 1, 'destination_type' => 'NEXT_SHIFT',
            'giver_id' => $this->actor->id, 'recipient_id' => $receiver->id, 'custody_holder_id' => $this->actor->id,
            'amount_sent' => '100000', 'outstanding_amount' => '100000', 'created_by' => $this->actor->id,
            'create_request_result_id' => $claim, 'current_request_result_id' => $claim, 'current_manifest' => '{}', ...$changes]);
    }

    /**
     * @param array<string,mixed> $changes */
    protected function handoverReceipt(string $line, array $changes = []): string
    {
        $source = DB::table('cash_handover_lines')->where('id', $line)->firstOrFail();

        return $this->row('cash_handover_receipts', ['code' => 'HR-'.Str::uuid(), 'site_id' => $this->site->id,
            'handover_id' => $source->handover_id, 'handover_line_id' => $line,
            'source_cash_session_id' => $source->source_cash_session_id, 'source_shift_id' => $source->source_shift_id,
            'source_period_id' => $source->source_period_id, 'destination_type' => $source->destination_type,
            'giver_id' => $source->giver_id, 'receiver_id' => $source->recipient_id, 'confirmed_by' => $source->recipient_id,
            'accepted_amount' => '40000', 'confirmed_at' => $this->stamp, 'evidence_note' => 'Physical receipt constraint fixture',
            'request_result_id' => $this->checkoutSchemaRequest('cash.handovers.receive'), 'receipt_manifest' => '{}', ...$changes]);
    }

    /**
     * @param array<string,mixed> $changes */
    protected function handoverCashSource(string $receipt, array $changes = []): string
    {
        $r = DB::table('cash_handover_receipts')->where('id', $receipt)->firstOrFail();

        return $this->row('cash_sources', ['code' => 'HS-'.Str::uuid(), 'site_id' => $r->site_id, 'source_kind' => 'HANDOVER_RECEIPT',
            'confirmed_amount' => $r->accepted_amount, 'giver_id' => $r->giver_id, 'receiver_id' => $r->receiver_id,
            'confirmed_by' => $r->receiver_id, 'confirmed_at' => $this->stamp, 'evidence_note' => 'Physical handover source constraint fixture',
            'request_result_id' => $r->request_result_id, 'handover_receipt_id' => $receipt, 'handover_destination_type' => 'NEXT_SHIFT', ...$changes]);
    }

    /**
     * @param array<string,mixed> $changes */
    protected function movement(array $changes = []): string
    {
        $receiver = User::factory()->create();
        $shift = $this->schemaSession['shift'];

        return $this->row('cash_fund_movements', ['code' => 'FM-'.Str::uuid(), 'site_id' => $this->site->id,
            'cash_session_id' => $this->schemaSession['id'], 'shift_id' => $shift->id, 'business_period_id' => $shift->business_period_id,
            'giver_id' => $this->actor->id, 'recipient_id' => $receiver->id, 'amount' => '100000', 'reason' => 'Mid-shift handoff',
            'created_by' => $this->actor->id, 'create_request_result_id' => $this->checkoutSchemaRequest('cash.fund-movements.create'),
            'create_manifest' => '{}', ...$changes]);
    }

    /**
     * @param array<string,mixed> $changes
     * @return array<string,mixed> */
    protected function movementActual(string $id, array $changes = []): array
    {
        $source = DB::table('cash_fund_movements')->where('id', $id)->firstOrFail();

        return ['status' => 'POSTING', 'actual_amount' => '40000', 'remainder_not_delivered' => true,
            'finalized_by' => $source->recipient_id, 'finalized_at' => $this->stamp,
            'finalize_request_result_id' => $this->checkoutSchemaRequest('cash.fund-movements.confirm'), 'finalization_manifest' => '{}',
            'finalization_reason' => 'Verified remainder not handed over', 'confirmed_by' => $source->recipient_id,
            'confirmed_at' => $this->stamp, 'cash_signed_amount' => '-40000', 'cash_balance_before' => '100000',
            'cash_balance_after' => '60000', 'cash_version_before' => 1, 'cash_version_after' => 2,
            'cash_sequence_before' => 1, 'cash_sequence_after' => 2, ...$changes];
    }
}
