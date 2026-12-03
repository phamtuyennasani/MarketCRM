<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Database\Schema\ColumnDefinition;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const TABLES = ['cash_counts', 'cash_handovers', 'cash_handover_lines', 'cash_handover_receipts', 'cash_handover_resolutions', 'cash_fund_movements'];

    private const OLD_SOURCE_VALUES = <<<'SQL'
status='CONFIRMED' AND version=1 AND confirmed_by=receiver_id AND CHAR_LENGTH(TRIM(code))>0 AND CHAR_LENGTH(TRIM(evidence_note))>0 AND ((source_kind='MANAGER_FUNDING_RECEIPT' AND confirmed_amount>0 AND giver_id IS NOT NULL AND intended_shift_id IS NULL AND intended_business_period_id IS NULL) OR (source_kind='ZERO_OPENING_COUNT' AND confirmed_amount=0 AND giver_id IS NULL AND intended_shift_id IS NOT NULL AND intended_business_period_id IS NOT NULL))
SQL;

    private const OLD_CASH_VALUES = '((sequence>=1 AND ((event_type=\'OPENING\' AND signed_amount>=0 AND source_type=\'CASH_SESSION\' AND source_id=cash_session_id AND cash_source_use_id IS NULL AND payment_receipt_id IS NULL) OR (event_type=\'FUNDING\' AND signed_amount>0 AND source_type=\'CASH_SOURCE_USE\' AND cash_source_use_id IS NOT NULL AND source_id=cash_source_use_id AND payment_receipt_id IS NULL) OR (event_type=\'CUSTOMER_RECEIPT\' AND signed_amount>0 AND source_type=\'PAYMENT_RECEIPT\' AND payment_receipt_id IS NOT NULL AND source_id=payment_receipt_id AND cash_source_use_id IS NULL)) AND refund_payout_id IS NULL) OR (sequence>=1 AND event_type=\'REFUND_PAYOUT\' AND signed_amount<0 AND source_type=\'REFUND_PAYOUT\' AND refund_payout_id IS NOT NULL AND source_id=refund_payout_id AND cash_source_use_id IS NULL AND payment_receipt_id IS NULL))';

    private int $foreignNumber = 0;

    private int $uniqueNumber = 0;

    public function up(): void
    {
        Schema::table('shift_close_snapshots', fn (Blueprint $t) => $this->unique($t, ['id', 'stock_count_id', 'site_id', 'shift_id', 'business_period_id']));
        Schema::create('cash_counts', function (Blueprint $t): void {
            $this->identity($t);
            $this->sessionScope($t);
            $this->uuid($t, 'stock_count_id');
            $t->unique('stock_count_id', 'm11_count_stock_once');
            $this->foreign($t, ['stock_count_id', 'site_id', 'shift_id', 'business_period_id'], 'stock_counts', ['id', 'site_id', 'shift_id', 'business_period_id']);
            $this->text($t, 'status', 20)->default('DRAFT');
            $t->unsignedInteger('version')->default(1);
            $t->unsignedBigInteger('cutoff_sequence');
            $t->unsignedInteger('cutoff_cash_version');
            $t->decimal('expected_amount', 20, 0);
            $t->json('source_manifest');
            $t->json('receivable_manifest');
            $this->text($t, 'cutoff_fingerprint', 64);
            $t->decimal('counted_amount', 20, 0)->nullable();
            $t->decimal('difference_amount', 20, 0)->nullable();
            $t->json('denominations')->nullable();
            $t->text('reason')->nullable();
            $this->user($t, 'created_by');
            foreach (['counted', 'submitted', 'approved', 'returned', 'cancelled', 'posted'] as $phase) {
                $this->user($t, $phase.'_by', true);
                $t->dateTime($phase.'_at', 6)->nullable();
            }
            $t->dateTime('started_at', 6);
            $t->dateTime('cutoff_at', 6);
            $t->unsignedInteger('approved_version')->nullable();
            $this->text($t, 'approved_fingerprint', 64)->nullable();
            $t->json('approval_manifest')->nullable();
            $t->text('return_reason')->nullable();
            $t->text('cancel_reason')->nullable();
            $this->uuid($t, 'shift_close_snapshot_id')->nullable();
            $this->foreign($t, ['shift_close_snapshot_id', 'stock_count_id', 'site_id', 'shift_id', 'business_period_id'], 'shift_close_snapshots', ['id', 'stock_count_id', 'site_id', 'shift_id', 'business_period_id']);
            $this->claim($t, 'begin_request_result_id');
            $this->claim($t, 'approve_request_result_id', true);
            $this->claim($t, 'close_request_result_id', true);
            $this->currentClaim($t);
            $this->uuid($t, 'live_cash_session_id')->nullable()->storedAs("CASE WHEN status<>'CANCELLED' THEN cash_session_id ELSE NULL END");
            $t->unique('live_cash_session_id', 'm11_count_session_once');
            $this->unique($t, ['id', 'site_id', 'cash_session_id', 'shift_id', 'business_period_id', 'counted_amount', 'status']);
            $t->index(['site_id', 'cutoff_at', 'id']);
            $t->timestamps(6);
        });
        $this->check('cash_counts', 'm11_count_values', "version>=1 AND cutoff_cash_version>=1 AND cutoff_sequence>=1 AND expected_amount>=0 AND cutoff_fingerprint REGEXP '^[0-9a-f]{64}$' AND JSON_TYPE(source_manifest)='OBJECT' AND JSON_TYPE(receivable_manifest)='ARRAY' AND JSON_TYPE(current_manifest)='OBJECT' AND status IN ('DRAFT','SUBMITTED','APPROVED','POSTING','POSTED','CANCELLED') AND (denominations IS NULL OR JSON_TYPE(denominations)='ARRAY')");
        $this->check('cash_counts', 'm11_count_input', '(counted_amount IS NULL AND difference_amount IS NULL AND counted_by IS NULL AND counted_at IS NULL) OR (counted_amount IS NOT NULL AND difference_amount IS NOT NULL AND counted_by IS NOT NULL AND counted_at IS NOT NULL AND counted_amount>=0 AND difference_amount=counted_amount-expected_amount)');
        $this->check('cash_counts', 'm11_count_approval', "(status IN ('DRAFT','SUBMITTED','CANCELLED') AND approved_by IS NULL AND approved_at IS NULL AND approved_version IS NULL AND approved_fingerprint IS NULL AND approval_manifest IS NULL AND approve_request_result_id IS NULL) OR (status IN ('APPROVED','POSTING','POSTED') AND counted_amount IS NOT NULL AND approved_by IS NOT NULL AND approved_at IS NOT NULL AND approved_version IS NOT NULL AND approved_version>=1 AND approved_fingerprint IS NOT NULL AND approved_fingerprint REGEXP '^[0-9a-f]{64}$' AND approval_manifest IS NOT NULL AND JSON_TYPE(approval_manifest)='OBJECT' AND approve_request_result_id IS NOT NULL AND ((status IN ('APPROVED','POSTING') AND version=approved_version) OR (status='POSTED' AND version=approved_version+1)) AND (difference_amount=0 OR (reason IS NOT NULL AND CHAR_LENGTH(TRIM(reason))>0)))");
        $this->check('cash_counts', 'm11_count_submit', "status<>'SUBMITTED' OR (counted_amount IS NOT NULL AND submitted_by IS NOT NULL AND submitted_at IS NOT NULL AND (difference_amount=0 OR (reason IS NOT NULL AND CHAR_LENGTH(TRIM(reason))>0)))");
        $this->check('cash_counts', 'm11_count_close', "(status NOT IN ('POSTING','POSTED') AND close_request_result_id IS NULL AND posted_by IS NULL AND posted_at IS NULL AND shift_close_snapshot_id IS NULL) OR (status='POSTING' AND close_request_result_id IS NOT NULL AND posted_by IS NULL AND posted_at IS NULL AND shift_close_snapshot_id IS NULL) OR (status='POSTED' AND close_request_result_id IS NOT NULL AND posted_by IS NOT NULL AND posted_at IS NOT NULL AND shift_close_snapshot_id IS NOT NULL)");
        $this->check('cash_counts', 'm11_count_cancel', "(status='CANCELLED' AND cancelled_by IS NOT NULL AND cancelled_at IS NOT NULL AND cancel_reason IS NOT NULL AND CHAR_LENGTH(TRIM(cancel_reason))>0) OR (status<>'CANCELLED' AND cancelled_by IS NULL AND cancelled_at IS NULL AND cancel_reason IS NULL)");
        foreach (['submitted', 'returned'] as $phase) {
            $this->check('cash_counts', 'm11_count_'.$phase.'_pair', "({$phase}_by IS NULL AND {$phase}_at IS NULL) OR ({$phase}_by IS NOT NULL AND {$phase}_at IS NOT NULL)");
        }

        Schema::create('cash_handovers', function (Blueprint $t): void {
            $this->identity($t);
            $this->sourceScope($t);
            $this->uuid($t, 'source_cash_count_id');
            $t->unique('source_cash_count_id', 'm11_handover_count_once');
            $this->text($t, 'source_count_status', 20)->default('POSTED');
            $t->decimal('counted_amount', 20, 0);
            $this->foreign($t, ['source_cash_count_id', 'site_id', 'source_cash_session_id', 'source_shift_id', 'source_period_id', 'counted_amount', 'source_count_status'], 'cash_counts', ['id', 'site_id', 'cash_session_id', 'shift_id', 'business_period_id', 'counted_amount', 'status']);
            $this->text($t, 'status', 20)->default('DRAFT');
            $t->unsignedInteger('version')->default(1);
            $this->user($t, 'created_by');
            $this->user($t, 'sent_by', true);
            $t->dateTime('sent_at', 6)->nullable();
            $t->json('sent_manifest')->nullable();
            $this->text($t, 'sent_fingerprint', 64)->nullable();
            $this->claim($t, 'create_request_result_id');
            $this->claim($t, 'send_request_result_id', true);
            $this->currentClaim($t);
            $this->unique($t, ['id', 'site_id', 'source_cash_session_id', 'source_shift_id', 'source_period_id']);
            $t->timestamps(6);
        });
        $this->check('cash_handovers', 'm11_handover_values', "source_count_status='POSTED' AND counted_amount>=0 AND version>=1 AND JSON_TYPE(current_manifest)='OBJECT' AND ((status='DRAFT' AND sent_by IS NULL AND sent_at IS NULL AND sent_manifest IS NULL AND sent_fingerprint IS NULL AND send_request_result_id IS NULL) OR (status='SENT' AND sent_by IS NOT NULL AND sent_at IS NOT NULL AND sent_manifest IS NOT NULL AND JSON_TYPE(sent_manifest)='OBJECT' AND sent_fingerprint IS NOT NULL AND sent_fingerprint REGEXP '^[0-9a-f]{64}$' AND send_request_result_id IS NOT NULL))");

        Schema::create('cash_handover_lines', function (Blueprint $t): void {
            $this->uuid($t, 'id')->primary();
            $this->uuid($t, 'handover_id');
            $this->site($t);
            $this->sourceScope($t);
            $this->foreign($t, ['handover_id', 'site_id', 'source_cash_session_id', 'source_shift_id', 'source_period_id'], 'cash_handovers', ['id', 'site_id', 'source_cash_session_id', 'source_shift_id', 'source_period_id']);
            $t->unsignedInteger('line_no');
            $t->unsignedTinyInteger('line_depth')->default(0);
            $this->uuid($t, 'parent_line_id')->nullable();
            $t->unsignedTinyInteger('parent_line_depth')->nullable();
            $this->text($t, 'parent_destination_type', 24)->nullable();
            $this->text($t, 'destination_type', 24);
            foreach (['giver_id', 'recipient_id', 'custody_holder_id', 'created_by'] as $user) {
                $this->user($t, $user);
            }
            foreach (['amount_sent', 'accepted_amount', 'documented_amount', 'outstanding_amount'] as $money) {
                $t->decimal($money, 20, 0)->default('0');
            }
            $this->text($t, 'status', 32)->default('SENT');
            $t->unsignedInteger('version')->default(1);
            $this->claim($t, 'create_request_result_id');
            $this->currentClaim($t);
            $t->unique(['handover_id', 'line_no'], 'm11_line_number');
            $this->unique($t, ['id', 'handover_id', 'site_id', 'source_cash_session_id', 'source_shift_id', 'source_period_id', 'line_depth', 'destination_type']);
            $this->unique($t, ['id', 'handover_id', 'site_id', 'source_cash_session_id', 'source_shift_id', 'source_period_id', 'destination_type', 'giver_id', 'recipient_id']);
            $this->unique($t, ['id', 'handover_id', 'site_id', 'source_cash_session_id', 'source_shift_id', 'source_period_id']);
            $t->timestamps(6);
        });
        Schema::table('cash_handover_lines', fn (Blueprint $t) => $this->foreign($t, ['parent_line_id', 'handover_id', 'site_id', 'source_cash_session_id', 'source_shift_id', 'source_period_id', 'parent_line_depth', 'parent_destination_type'], 'cash_handover_lines', ['id', 'handover_id', 'site_id', 'source_cash_session_id', 'source_shift_id', 'source_period_id', 'line_depth', 'destination_type']));
        $this->check('cash_handover_lines', 'm11_line_values', "line_no>=1 AND version>=1 AND amount_sent>0 AND accepted_amount>=0 AND documented_amount>=0 AND outstanding_amount>=0 AND amount_sent=accepted_amount+documented_amount+outstanding_amount AND JSON_TYPE(current_manifest)='OBJECT' AND destination_type IN ('NEXT_SHIFT','MANAGER','RETAINED') AND custody_holder_id=giver_id AND (destination_type<>'MANAGER' OR giver_id<>recipient_id) AND (destination_type<>'RETAINED' OR recipient_id=giver_id)");
        $this->check('cash_handover_lines', 'm11_line_parent', "(line_depth=0 AND parent_line_id IS NULL AND parent_line_depth IS NULL AND parent_destination_type IS NULL) OR (line_depth=1 AND parent_line_id IS NOT NULL AND parent_line_id<>id AND parent_line_depth IS NOT NULL AND parent_line_depth=0 AND parent_destination_type IS NOT NULL AND parent_destination_type='RETAINED' AND destination_type IN ('NEXT_SHIFT','MANAGER'))");
        $this->check('cash_handover_lines', 'm11_line_status', "(status='SENT' AND accepted_amount=0 AND documented_amount=0) OR (status='PARTIALLY_ACCEPTED' AND accepted_amount>0 AND outstanding_amount>0) OR (status='ACCEPTED' AND accepted_amount=amount_sent AND documented_amount=0 AND outstanding_amount=0) OR (status='DISPUTED' AND outstanding_amount>0) OR (status='RESOLVED_WITH_DISCREPANCY' AND documented_amount>0 AND outstanding_amount=0) OR (status='RETAINED' AND destination_type='RETAINED' AND outstanding_amount>0)");

        Schema::create('cash_handover_receipts', function (Blueprint $t): void {
            $this->identity($t);
            $this->uuid($t, 'handover_id');
            $this->uuid($t, 'handover_line_id');
            $this->sourceScope($t);
            $this->text($t, 'destination_type', 24);
            $this->user($t, 'giver_id');
            $this->user($t, 'receiver_id');
            $this->user($t, 'confirmed_by');
            $t->decimal('accepted_amount', 20, 0);
            $t->dateTime('confirmed_at', 6);
            $t->text('evidence_note');
            $t->boolean('same_keeper_recount')->default(false);
            $this->text($t, 'status', 20)->default('POSTING');
            $t->unsignedInteger('version')->default(1);
            $this->uuid($t, 'cash_source_id')->nullable();
            $t->unique('cash_source_id', 'm11_receipt_source_once');
            $this->claim($t, 'request_result_id');
            $t->unique('request_result_id', 'm11_receipt_claim_once');
            $t->json('receipt_manifest');
            $this->foreign($t, ['handover_line_id', 'handover_id', 'site_id', 'source_cash_session_id', 'source_shift_id', 'source_period_id', 'destination_type', 'giver_id', 'receiver_id'], 'cash_handover_lines', ['id', 'handover_id', 'site_id', 'source_cash_session_id', 'source_shift_id', 'source_period_id', 'destination_type', 'giver_id', 'recipient_id']);
            $this->unique($t, ['id', 'site_id', 'accepted_amount', 'giver_id', 'receiver_id', 'request_result_id', 'destination_type']);
            $t->timestamps(6);
        });
        $this->check('cash_handover_receipts', 'm11_receipt_values', "accepted_amount>0 AND version=1 AND confirmed_by=receiver_id AND CHAR_LENGTH(TRIM(evidence_note))>0 AND JSON_TYPE(receipt_manifest)='OBJECT' AND same_keeper_recount IN (0,1) AND ((giver_id<>receiver_id AND same_keeper_recount=0) OR (giver_id=receiver_id AND destination_type='NEXT_SHIFT' AND same_keeper_recount=1)) AND ((destination_type='MANAGER' AND cash_source_id IS NULL AND status IN ('POSTING','POSTED')) OR (destination_type='NEXT_SHIFT' AND ((status='POSTING' AND cash_source_id IS NULL) OR (status='POSTED' AND cash_source_id IS NOT NULL))))");

        Schema::create('cash_handover_resolutions', function (Blueprint $t): void {
            $this->identity($t);
            $this->uuid($t, 'handover_id');
            $this->uuid($t, 'handover_line_id');
            $this->sourceScope($t);
            $this->text($t, 'resolution_kind', 32);
            $t->decimal('amount', 20, 0);
            $this->user($t, 'responsible_user_id');
            $this->user($t, 'actor_id');
            $t->text('reason');
            $t->text('evidence_note');
            $t->dateTime('decided_at', 6);
            $this->claim($t, 'request_result_id');
            $t->unique('request_result_id', 'm11_resolution_claim_once');
            $t->unsignedInteger('version')->default(1);
            $t->json('resolution_manifest');
            $this->foreign($t, ['handover_line_id', 'handover_id', 'site_id', 'source_cash_session_id', 'source_shift_id', 'source_period_id'], 'cash_handover_lines', ['id', 'handover_id', 'site_id', 'source_cash_session_id', 'source_shift_id', 'source_period_id']);
            $t->timestamps(6);
        });
        $this->check('cash_handover_resolutions', 'm11_resolution_values', "version=1 AND CHAR_LENGTH(TRIM(reason))>0 AND CHAR_LENGTH(TRIM(evidence_note))>0 AND JSON_TYPE(resolution_manifest)='OBJECT' AND ((resolution_kind='DISPUTE_ACK' AND amount>=0) OR (resolution_kind='RESPONSIBILITY_DECISION' AND amount>0))");

        Schema::create('cash_fund_movements', function (Blueprint $t): void {
            $this->identity($t);
            $this->sessionScope($t);
            $this->text($t, 'movement_kind', 32)->default('MID_SHIFT_REMITTANCE');
            $this->text($t, 'destination_type', 24)->default('MANAGER');
            foreach (['giver_id', 'recipient_id', 'created_by'] as $user) {
                $this->user($t, $user);
            }
            $t->decimal('amount', 20, 0);
            $t->text('reason');
            $this->claim($t, 'create_request_result_id');
            $t->unique('create_request_result_id', 'm11_movement_create_once');
            $t->json('create_manifest');
            $this->text($t, 'status', 24)->default('PENDING_CONFIRMATION');
            $t->unsignedInteger('version')->default(1);
            foreach (['finalized', 'confirmed', 'cancelled'] as $phase) {
                $this->user($t, $phase.'_by', true);
            }
            $t->dateTime('finalized_at', 6)->nullable();
            $t->dateTime('confirmed_at', 6)->nullable();
            $this->claim($t, 'finalize_request_result_id', true);
            $t->unique('finalize_request_result_id', 'm11_movement_finalize_once');
            $t->json('finalization_manifest')->nullable();
            $t->text('finalization_reason')->nullable();
            $t->boolean('confirmed_not_delivered')->nullable();
            $t->boolean('remainder_not_delivered')->nullable();
            $t->decimal('actual_amount', 20, 0)->nullable();
            $t->decimal('cash_signed_amount', 20, 0)->nullable();
            $this->text($t, 'cash_event_type', 24)->default('MID_SHIFT_REMITTANCE');
            $this->uuid($t, 'cash_event_id')->nullable();
            $t->unique('cash_event_id', 'm11_movement_event_once');
            foreach (['cash_balance_before', 'cash_balance_after'] as $money) {
                $t->decimal($money, 20, 0)->nullable();
            }
            foreach (['cash_version_before', 'cash_version_after'] as $version) {
                $t->unsignedInteger($version)->nullable();
            }
            foreach (['cash_sequence_before', 'cash_sequence_after'] as $sequence) {
                $t->unsignedBigInteger($sequence)->nullable();
            }
            $this->unique($t, ['id', 'cash_session_id', 'site_id', 'shift_id', 'business_period_id', 'cash_signed_amount', 'confirmed_by']);
            $t->index(['cash_session_id', 'status', 'id']);
            $t->timestamps(6);
        });
        $this->check('cash_fund_movements', 'm11_movement_values', "movement_kind='MID_SHIFT_REMITTANCE' AND destination_type='MANAGER' AND giver_id<>recipient_id AND created_by=giver_id AND amount>0 AND CHAR_LENGTH(TRIM(reason))>0 AND JSON_TYPE(create_manifest)='OBJECT' AND cash_event_type='MID_SHIFT_REMITTANCE'");
        $emptyCash = 'actual_amount IS NULL AND cash_signed_amount IS NULL AND confirmed_by IS NULL AND confirmed_at IS NULL AND remainder_not_delivered IS NULL AND cash_event_id IS NULL AND cash_balance_before IS NULL AND cash_balance_after IS NULL AND cash_version_before IS NULL AND cash_version_after IS NULL AND cash_sequence_before IS NULL AND cash_sequence_after IS NULL';
        $terminal = "finalized_by IS NOT NULL AND finalized_at IS NOT NULL AND finalize_request_result_id IS NOT NULL AND finalization_manifest IS NOT NULL AND JSON_TYPE(finalization_manifest)='OBJECT'";
        $actual = 'actual_amount IS NOT NULL AND actual_amount>0 AND actual_amount<=amount AND cash_signed_amount IS NOT NULL AND cash_signed_amount=-actual_amount AND confirmed_by IS NOT NULL AND confirmed_by=recipient_id AND finalized_by=confirmed_by AND confirmed_at IS NOT NULL AND cancelled_by IS NULL AND confirmed_not_delivered IS NULL AND remainder_not_delivered IS NOT NULL AND remainder_not_delivered IN (0,1) AND cash_balance_before IS NOT NULL AND cash_balance_after IS NOT NULL AND cash_balance_before>=0 AND cash_balance_after>=0 AND cash_balance_after=cash_balance_before-actual_amount AND cash_version_before IS NOT NULL AND cash_version_before>=1 AND cash_version_after IS NOT NULL AND cash_version_after=cash_version_before+1 AND cash_sequence_before IS NOT NULL AND cash_sequence_before>=1 AND cash_sequence_after IS NOT NULL AND cash_sequence_after=cash_sequence_before+1 AND ((actual_amount=amount AND remainder_not_delivered=0) OR (actual_amount<amount AND remainder_not_delivered=1 AND finalization_reason IS NOT NULL AND CHAR_LENGTH(TRIM(finalization_reason))>0))';
        $this->check('cash_fund_movements', 'm11_movement_phase', "(status='PENDING_CONFIRMATION' AND version=1 AND {$emptyCash} AND finalized_by IS NULL AND finalized_at IS NULL AND finalize_request_result_id IS NULL AND finalization_manifest IS NULL AND finalization_reason IS NULL AND cancelled_by IS NULL AND confirmed_not_delivered IS NULL) OR (status='CANCELLED' AND version=2 AND {$emptyCash} AND {$terminal} AND cancelled_by IS NOT NULL AND cancelled_by=finalized_by AND confirmed_not_delivered IS NOT NULL AND confirmed_not_delivered=1 AND finalization_reason IS NOT NULL AND CHAR_LENGTH(TRIM(finalization_reason))>0) OR (status IN ('POSTING','POSTED') AND {$terminal} AND {$actual} AND ((status='POSTING' AND version=1 AND cash_event_id IS NULL) OR (status='POSTED' AND version=2 AND cash_event_id IS NOT NULL)))");

        Schema::table('cash_sources', function (Blueprint $t): void {
            $this->uuid($t, 'handover_receipt_id')->nullable();
            $this->text($t, 'handover_destination_type', 24)->nullable();
            $t->unique('handover_receipt_id', 'm11_source_receipt_once');
            $this->unique($t, ['id', 'site_id', 'handover_receipt_id', 'confirmed_amount', 'giver_id', 'receiver_id', 'request_result_id']);
            $this->foreign($t, ['handover_receipt_id', 'site_id', 'confirmed_amount', 'giver_id', 'receiver_id', 'request_result_id', 'handover_destination_type'], 'cash_handover_receipts', ['id', 'site_id', 'accepted_amount', 'giver_id', 'receiver_id', 'request_result_id', 'destination_type']);
        });
        Schema::table('cash_handover_receipts', fn (Blueprint $t) => $this->foreign($t, ['cash_source_id', 'site_id', 'id', 'accepted_amount', 'giver_id', 'receiver_id', 'request_result_id'], 'cash_sources', ['id', 'site_id', 'handover_receipt_id', 'confirmed_amount', 'giver_id', 'receiver_id', 'request_result_id']));
        Schema::table('cash_events', function (Blueprint $t): void {
            $this->uuid($t, 'cash_fund_movement_id')->nullable();
            $this->unique($t, ['id', 'cash_fund_movement_id', 'cash_session_id', 'site_id', 'shift_id', 'business_period_id', 'signed_amount', 'actor_id', 'event_type']);
            $this->foreign($t, ['cash_fund_movement_id', 'cash_session_id', 'site_id', 'shift_id', 'business_period_id', 'signed_amount', 'actor_id'], 'cash_fund_movements', ['id', 'cash_session_id', 'site_id', 'shift_id', 'business_period_id', 'cash_signed_amount', 'confirmed_by']);
        });
        Schema::table('cash_fund_movements', fn (Blueprint $t) => $this->foreign($t, ['cash_event_id', 'id', 'cash_session_id', 'site_id', 'shift_id', 'business_period_id', 'cash_signed_amount', 'confirmed_by', 'cash_event_type'], 'cash_events', ['id', 'cash_fund_movement_id', 'cash_session_id', 'site_id', 'shift_id', 'business_period_id', 'signed_amount', 'actor_id', 'event_type']));
        DB::statement('ALTER TABLE cash_sources DROP CHECK cash_sources_values_check');
        $this->check('cash_sources', 'cash_sources_values_check', '('.self::OLD_SOURCE_VALUES.") AND handover_receipt_id IS NULL AND handover_destination_type IS NULL OR (status='CONFIRMED' AND version=1 AND source_kind='HANDOVER_RECEIPT' AND confirmed_amount>0 AND giver_id IS NOT NULL AND confirmed_by=receiver_id AND request_result_id IS NOT NULL AND CHAR_LENGTH(TRIM(code))>0 AND CHAR_LENGTH(TRIM(evidence_note))>0 AND intended_shift_id IS NULL AND intended_business_period_id IS NULL AND handover_receipt_id IS NOT NULL AND handover_destination_type IS NOT NULL AND handover_destination_type='NEXT_SHIFT')");
        DB::statement('ALTER TABLE cash_events DROP CHECK cash_events_values_check');
        $this->check('cash_events', 'cash_events_values_check', '('.self::OLD_CASH_VALUES.") AND cash_fund_movement_id IS NULL OR (sequence>=1 AND event_type='MID_SHIFT_REMITTANCE' AND signed_amount<0 AND source_type='CASH_FUND_MOVEMENT' AND cash_fund_movement_id IS NOT NULL AND source_id=cash_fund_movement_id AND cash_source_use_id IS NULL AND payment_receipt_id IS NULL AND refund_payout_id IS NULL)");
        foreach (array_diff(self::TABLES, ['cash_handover_lines']) as $table) {
            $this->check($table, 'm11_'.$table.'_code_check', 'CHAR_LENGTH(TRIM(code))>0');
        }
    }

    public function down(): void
    {
        // Preflight every business row and typed branch BEFORE the first DDL.
        foreach (self::TABLES as $table) {
            if (Schema::hasTable($table) && DB::table($table)->exists()) {
                throw new RuntimeException('Refuse M11 downgrade with cash-close history; restore the reviewed pre-M11 backup.');
            }
        }
        if ((Schema::hasColumn('cash_sources', 'handover_receipt_id') && DB::table('cash_sources')->whereNotNull('handover_receipt_id')->orWhereNotNull('handover_destination_type')->orWhere('source_kind', 'HANDOVER_RECEIPT')->exists())
            || (Schema::hasColumn('cash_events', 'cash_fund_movement_id') && DB::table('cash_events')->whereNotNull('cash_fund_movement_id')->orWhere('event_type', 'MID_SHIFT_REMITTANCE')->orWhere('source_type', 'CASH_FUND_MOVEMENT')->exists())) {
            throw new RuntimeException('Refuse M11 downgrade with typed cash source/event history.');
        }
        $keys = DB::select("SELECT TABLE_NAME AS tbl, CONSTRAINT_NAME AS name FROM information_schema.table_constraints WHERE CONSTRAINT_SCHEMA=DATABASE() AND CONSTRAINT_TYPE='FOREIGN KEY' AND LEFT(CONSTRAINT_NAME,6)='m11_fk' ORDER BY TABLE_NAME,CONSTRAINT_NAME");
        foreach ($keys as $key) {
            DB::statement('ALTER TABLE `'.$key->tbl.'` DROP FOREIGN KEY `'.$key->name.'`');
        }
        DB::statement('ALTER TABLE cash_sources DROP CHECK cash_sources_values_check');
        $this->check('cash_sources', 'cash_sources_values_check', self::OLD_SOURCE_VALUES);
        DB::statement('ALTER TABLE cash_events DROP CHECK cash_events_values_check');
        $this->check('cash_events', 'cash_events_values_check', self::OLD_CASH_VALUES);
        foreach (['cash_sources', 'cash_events', 'shift_close_snapshots'] as $table) {
            $indexes = DB::select("SELECT DISTINCT INDEX_NAME AS name FROM information_schema.statistics WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=? AND LEFT(INDEX_NAME,4)='m11_'", [$table]);
            foreach ($indexes as $index) {
                DB::statement('ALTER TABLE `'.$table.'` DROP INDEX `'.$index->name.'`');
            }
        }
        if (Schema::hasColumn('cash_sources', 'handover_receipt_id')) {
            Schema::table('cash_sources', fn (Blueprint $t) => $t->dropColumn(['handover_receipt_id', 'handover_destination_type']));
        }
        if (Schema::hasColumn('cash_events', 'cash_fund_movement_id')) {
            Schema::table('cash_events', fn (Blueprint $t) => $t->dropColumn('cash_fund_movement_id'));
        }
        foreach (array_reverse(self::TABLES) as $table) {
            Schema::dropIfExists($table);
        }
    }

    private function uuid(Blueprint $t, string $name): ColumnDefinition
    {
        return $t->char($name, 36)->charset('ascii')->collation('ascii_bin');
    }

    private function text(Blueprint $t, string $name, int $length): ColumnDefinition
    {
        return $t->string($name, $length)->charset('ascii')->collation('ascii_bin');
    }

    private function identity(Blueprint $t): void
    {
        $this->uuid($t, 'id')->primary();
        $this->text($t, 'code', 64);
        $this->site($t);
        $t->unique(['site_id', 'code'], 'm11_'.$t->getTable().'_code');
    }

    private function site(Blueprint $t): void
    {
        $this->uuid($t, 'site_id');
        $this->foreign($t, ['site_id'], 'sites', ['id']);
    }

    private function user(Blueprint $t, string $column, bool $nullable = false): void
    {
        $field = $this->uuid($t, $column);
        if ($nullable) {
            $field->nullable();
        }
        $this->foreign($t, [$column], 'users', ['id']);
    }

    private function claim(Blueprint $t, string $column, bool $nullable = false): void
    {
        $field = $this->uuid($t, $column);
        if ($nullable) {
            $field->nullable();
        }
        $this->foreign($t, [$column], 'request_results', ['id']);
    }

    private function currentClaim(Blueprint $t): void
    {
        $this->claim($t, 'current_request_result_id');
        $t->json('current_manifest');
    }

    private function sessionScope(Blueprint $t): void
    {
        foreach (['cash_session_id', 'shift_id', 'business_period_id'] as $column) {
            $this->uuid($t, $column);
        }
        $this->foreign($t, ['cash_session_id', 'site_id', 'shift_id', 'business_period_id'], 'cash_sessions', ['id', 'site_id', 'shift_id', 'business_period_id']);
    }

    private function sourceScope(Blueprint $t): void
    {
        foreach (['source_cash_session_id', 'source_shift_id', 'source_period_id'] as $column) {
            $this->uuid($t, $column);
        }
        $this->foreign($t, ['source_cash_session_id', 'site_id', 'source_shift_id', 'source_period_id'], 'cash_sessions', ['id', 'site_id', 'shift_id', 'business_period_id']);
    }

    /**
     * @param list<string> $columns
     * @param list<string> $references */
    private function foreign(Blueprint $t, array $columns, string $target, array $references): void
    {
        $name = 'm11_fk'.str_pad((string) ++$this->foreignNumber, 3, '0', STR_PAD_LEFT);
        $t->foreign($columns, $name)->references($references)->on($target)->restrictOnDelete()->restrictOnUpdate();
    }

    /**
     * @param list<string> $columns */
    private function unique(Blueprint $t, array $columns): void
    {
        $t->unique($columns, 'm11_u'.str_pad((string) ++$this->uniqueNumber, 3, '0', STR_PAD_LEFT));
    }

    private function check(string $table, string $name, string $expression): void
    {
        DB::statement('ALTER TABLE '.$table.' ADD CONSTRAINT '.$name.' CHECK ('.$expression.')');
    }
};
