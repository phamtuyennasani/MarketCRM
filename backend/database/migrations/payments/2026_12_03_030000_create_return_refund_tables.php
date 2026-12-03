<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const TABLES = ['return_financial_resolutions', 'refund_payout_intents', 'refund_payouts'];

    private const OLD_OBLIGATION = 'source_type=\'CORRECTION\' AND approved_amount>0 AND paid_amount=0 AND reserved_amount=0 AND remaining_amount=approved_amount AND approved_amount=paid_amount+remaining_amount AND reserved_amount>=0 AND reserved_amount<=remaining_amount AND version=1 AND status=\'APPROVED_PENDING_PAYOUT\' AND ((receipt_kind=\'CHECKOUT\' AND sale_id IS NOT NULL) OR (receipt_kind=\'DEBT_COLLECTION\' AND sale_id IS NULL)) AND ((beneficiary_kind=\'CUSTOMER\' AND customer_id IS NOT NULL AND beneficiary_key=customer_id AND recipient_reference IS NULL) OR (beneficiary_kind=\'REFERENCE\' AND customer_id IS NULL AND recipient_reference IS NOT NULL AND CHAR_LENGTH(TRIM(recipient_reference))>0 AND beneficiary_key=recipient_reference))';

    private const NEW_OBLIGATION = 'approved_amount>0 AND paid_amount>=0 AND remaining_amount>=0 AND approved_amount=paid_amount+remaining_amount AND reserved_amount>=0 AND reserved_amount<=remaining_amount AND version>=1 AND ((status=\'APPROVED_PENDING_PAYOUT\' AND paid_amount=0 AND remaining_amount>0) OR (status=\'PARTIALLY_PAID\' AND paid_amount>0 AND paid_amount<approved_amount AND remaining_amount>0) OR (status=\'SETTLED\' AND paid_amount=approved_amount AND remaining_amount=0 AND reserved_amount=0)) AND ((beneficiary_kind=\'CUSTOMER\' AND customer_id IS NOT NULL AND beneficiary_key=customer_id AND recipient_reference IS NULL) OR (beneficiary_kind=\'REFERENCE\' AND customer_id IS NULL AND recipient_reference IS NOT NULL AND CHAR_LENGTH(TRIM(recipient_reference))>0 AND beneficiary_key=recipient_reference)) AND ((source_type=\'CORRECTION\' AND settlement_correction_id IS NOT NULL AND settlement_correction_id=source_id AND correction_refund_source_id IS NOT NULL AND return_financial_resolution_id IS NULL AND receipt_kind IS NOT NULL AND ((receipt_kind=\'CHECKOUT\' AND sale_id IS NOT NULL) OR (receipt_kind=\'DEBT_COLLECTION\' AND sale_id IS NULL))) OR (source_type=\'RETURN\' AND return_financial_resolution_id IS NOT NULL AND return_financial_resolution_id=source_id AND sale_id IS NOT NULL AND settlement_correction_id IS NULL AND correction_refund_source_id IS NULL AND receipt_kind IS NULL))';

    private const OLD_ENTRY_VALUES = 'sequence>=1 AND balance_before>=0 AND balance_after>=0 AND balance_after=balance_before+signed_amount AND ((entry_type=\'OPENING\' AND signed_amount>=0 AND shift_id IS NULL AND business_period_id IS NULL) OR (entry_type=\'ADJUSTMENT\' AND signed_amount<>0 AND shift_id IS NOT NULL AND business_period_id IS NOT NULL) OR (entry_type=\'SALE_CREDIT\' AND signed_amount>0 AND shift_id IS NOT NULL AND business_period_id IS NOT NULL) OR (entry_type=\'DEBT_COLLECTION\' AND signed_amount<0 AND shift_id IS NOT NULL AND business_period_id IS NOT NULL) OR (entry_type=\'CORRECTION\' AND signed_amount<>0 AND shift_id IS NOT NULL AND business_period_id IS NOT NULL))';

    private const NEW_ENTRY_VALUES = 'sequence>=1 AND balance_before>=0 AND balance_after>=0 AND balance_after=balance_before+signed_amount AND ((entry_type=\'OPENING\' AND signed_amount>=0 AND shift_id IS NULL AND business_period_id IS NULL) OR (entry_type=\'ADJUSTMENT\' AND signed_amount<>0 AND shift_id IS NOT NULL AND business_period_id IS NOT NULL) OR (entry_type=\'SALE_CREDIT\' AND signed_amount>0 AND shift_id IS NOT NULL AND business_period_id IS NOT NULL) OR (entry_type=\'DEBT_COLLECTION\' AND signed_amount<0 AND shift_id IS NOT NULL AND business_period_id IS NOT NULL) OR (entry_type=\'CORRECTION\' AND signed_amount<>0 AND shift_id IS NOT NULL AND business_period_id IS NOT NULL) OR (entry_type=\'RETURN_DEBT_CANCEL\' AND signed_amount<0 AND shift_id IS NOT NULL AND business_period_id IS NOT NULL))';

    private const OLD_ENTRY_SOURCE = '((((source_type=\'OPENING_RECEIVABLE\' AND source_leg=\'OPENING\' AND entry_type=\'OPENING\' AND opening_receivable_id IS NOT NULL AND opening_receivable_id=source_id AND receivable_adjustment_id IS NULL AND sale_settlement_snapshot_id IS NULL AND payment_receipt_id IS NULL) OR (source_type=\'RECEIVABLE_ADJUSTMENT\' AND source_leg=\'ADJUSTMENT\' AND entry_type=\'ADJUSTMENT\' AND receivable_adjustment_id IS NOT NULL AND receivable_adjustment_id=source_id AND opening_receivable_id IS NULL AND sale_settlement_snapshot_id IS NULL AND payment_receipt_id IS NULL) OR (source_type=\'SALE_SETTLEMENT_SNAPSHOT\' AND source_leg=\'SALE_CREDIT\' AND entry_type=\'SALE_CREDIT\' AND sale_settlement_snapshot_id IS NOT NULL AND sale_settlement_snapshot_id=source_id AND opening_receivable_id IS NULL AND receivable_adjustment_id IS NULL AND payment_receipt_id IS NULL AND reversal_of_id IS NULL) OR (source_type=\'PAYMENT_RECEIPT\' AND source_leg=\'DEBT_COLLECTION\' AND entry_type=\'DEBT_COLLECTION\' AND payment_receipt_id IS NOT NULL AND payment_receipt_id=source_id AND opening_receivable_id IS NULL AND receivable_adjustment_id IS NULL AND sale_settlement_snapshot_id IS NULL AND reversal_of_id IS NULL)) AND settlement_correction_id IS NULL AND settlement_correction_effect_id IS NULL AND correction_effect_no IS NULL) OR (source_type=\'SETTLEMENT_CORRECTION\' AND entry_type=\'CORRECTION\' AND settlement_correction_id IS NOT NULL AND settlement_correction_effect_id IS NOT NULL AND correction_effect_no IS NOT NULL AND correction_effect_no>=1 AND source_id=settlement_correction_id AND source_leg=CONCAT(\'ACCOUNT_EFFECT:\',correction_effect_no) AND signed_amount<>0 AND opening_receivable_id IS NULL AND receivable_adjustment_id IS NULL AND sale_settlement_snapshot_id IS NULL AND payment_receipt_id IS NULL AND reversal_of_id IS NULL))';

    private const NEW_ENTRY_SOURCE = '((((((source_type=\'OPENING_RECEIVABLE\' AND source_leg=\'OPENING\' AND entry_type=\'OPENING\' AND opening_receivable_id IS NOT NULL AND opening_receivable_id=source_id AND receivable_adjustment_id IS NULL AND sale_settlement_snapshot_id IS NULL AND payment_receipt_id IS NULL) OR (source_type=\'RECEIVABLE_ADJUSTMENT\' AND source_leg=\'ADJUSTMENT\' AND entry_type=\'ADJUSTMENT\' AND receivable_adjustment_id IS NOT NULL AND receivable_adjustment_id=source_id AND opening_receivable_id IS NULL AND sale_settlement_snapshot_id IS NULL AND payment_receipt_id IS NULL) OR (source_type=\'SALE_SETTLEMENT_SNAPSHOT\' AND source_leg=\'SALE_CREDIT\' AND entry_type=\'SALE_CREDIT\' AND sale_settlement_snapshot_id IS NOT NULL AND sale_settlement_snapshot_id=source_id AND opening_receivable_id IS NULL AND receivable_adjustment_id IS NULL AND payment_receipt_id IS NULL AND reversal_of_id IS NULL) OR (source_type=\'PAYMENT_RECEIPT\' AND source_leg=\'DEBT_COLLECTION\' AND entry_type=\'DEBT_COLLECTION\' AND payment_receipt_id IS NOT NULL AND payment_receipt_id=source_id AND opening_receivable_id IS NULL AND receivable_adjustment_id IS NULL AND sale_settlement_snapshot_id IS NULL AND reversal_of_id IS NULL)) AND settlement_correction_id IS NULL AND settlement_correction_effect_id IS NULL AND correction_effect_no IS NULL) OR (source_type=\'SETTLEMENT_CORRECTION\' AND entry_type=\'CORRECTION\' AND settlement_correction_id IS NOT NULL AND settlement_correction_effect_id IS NOT NULL AND correction_effect_no IS NOT NULL AND correction_effect_no>=1 AND source_id=settlement_correction_id AND source_leg=CONCAT(\'ACCOUNT_EFFECT:\',correction_effect_no) AND signed_amount<>0 AND opening_receivable_id IS NULL AND receivable_adjustment_id IS NULL AND sale_settlement_snapshot_id IS NULL AND payment_receipt_id IS NULL AND reversal_of_id IS NULL)) AND return_financial_resolution_id IS NULL) OR (source_type=\'RETURN_FINANCIAL_RESOLUTION\' AND source_leg=\'RETURN_DEBT_CANCEL\' AND entry_type=\'RETURN_DEBT_CANCEL\' AND return_financial_resolution_id IS NOT NULL AND source_id=return_financial_resolution_id AND signed_amount<0 AND opening_receivable_id IS NULL AND receivable_adjustment_id IS NULL AND sale_settlement_snapshot_id IS NULL AND payment_receipt_id IS NULL AND settlement_correction_id IS NULL AND settlement_correction_effect_id IS NULL AND correction_effect_no IS NULL AND reversal_of_id IS NULL))';

    private const OLD_CASH_VALUES = 'sequence>=1 AND ((event_type=\'OPENING\' AND signed_amount>=0 AND source_type=\'CASH_SESSION\' AND source_id=cash_session_id AND cash_source_use_id IS NULL AND payment_receipt_id IS NULL) OR (event_type=\'FUNDING\' AND signed_amount>0 AND source_type=\'CASH_SOURCE_USE\' AND cash_source_use_id IS NOT NULL AND source_id=cash_source_use_id AND payment_receipt_id IS NULL) OR (event_type=\'CUSTOMER_RECEIPT\' AND signed_amount>0 AND source_type=\'PAYMENT_RECEIPT\' AND payment_receipt_id IS NOT NULL AND source_id=payment_receipt_id AND cash_source_use_id IS NULL))';

    private const NEW_CASH_VALUES = '((sequence>=1 AND ((event_type=\'OPENING\' AND signed_amount>=0 AND source_type=\'CASH_SESSION\' AND source_id=cash_session_id AND cash_source_use_id IS NULL AND payment_receipt_id IS NULL) OR (event_type=\'FUNDING\' AND signed_amount>0 AND source_type=\'CASH_SOURCE_USE\' AND cash_source_use_id IS NOT NULL AND source_id=cash_source_use_id AND payment_receipt_id IS NULL) OR (event_type=\'CUSTOMER_RECEIPT\' AND signed_amount>0 AND source_type=\'PAYMENT_RECEIPT\' AND payment_receipt_id IS NOT NULL AND source_id=payment_receipt_id AND cash_source_use_id IS NULL)) AND refund_payout_id IS NULL) OR (sequence>=1 AND event_type=\'REFUND_PAYOUT\' AND signed_amount<0 AND source_type=\'REFUND_PAYOUT\' AND refund_payout_id IS NOT NULL AND source_id=refund_payout_id AND cash_source_use_id IS NULL AND payment_receipt_id IS NULL))';

    public function up(): void
    {
        if (DB::table('refund_obligations')->whereRaw('NOT ('.self::OLD_OBLIGATION.')')->exists()) {
            throw new RuntimeException('Refuse M10 upgrade with invalid B15 obligation history before DDL.');
        }
        Schema::create('return_financial_resolutions', function (Blueprint $table): void {
            $table->char('id', 36)->charset('ascii')->collation('ascii_bin')->primary();
            $table->char('sale_id', 36)->charset('ascii')->collation('ascii_bin');
            $table->char('site_id', 36)->charset('ascii')->collation('ascii_bin');
            $table->char('source_id', 36)->charset('ascii')->collation('ascii_bin');
            $table->char('sale_return_id', 36)->charset('ascii')->collation('ascii_bin')->nullable();
            $table->char('sale_correction_id', 36)->charset('ascii')->collation('ascii_bin')->nullable();
            $table->char('source_shift_id', 36)->charset('ascii')->collation('ascii_bin');
            $table->char('source_period_id', 36)->charset('ascii')->collation('ascii_bin');
            $table->char('created_by', 36)->charset('ascii')->collation('ascii_bin');
            $table->char('create_request_result_id', 36)->charset('ascii')->collation('ascii_bin');
            $table->char('sale_settlement_snapshot_id', 36)->charset('ascii')->collation('ascii_bin')->nullable();
            $table->char('payment_receipt_id', 36)->charset('ascii')->collation('ascii_bin')->nullable();
            $table->char('customer_id', 36)->charset('ascii')->collation('ascii_bin')->nullable();
            $table->char('account_id', 36)->charset('ascii')->collation('ascii_bin')->nullable();
            $table->char('opening_receivable_id', 36)->charset('ascii')->collation('ascii_bin')->nullable();
            $table->char('posting_shift_id', 36)->charset('ascii')->collation('ascii_bin')->nullable();
            $table->char('posting_period_id', 36)->charset('ascii')->collation('ascii_bin')->nullable();
            $table->char('posting_cash_session_id', 36)->charset('ascii')->collation('ascii_bin')->nullable();
            $table->char('approved_by', 36)->charset('ascii')->collation('ascii_bin')->nullable();
            $table->char('approve_request_result_id', 36)->charset('ascii')->collation('ascii_bin')->nullable();
            $table->char('debt_entry_id', 36)->charset('ascii')->collation('ascii_bin')->nullable();
            $table->char('refund_obligation_id', 36)->charset('ascii')->collation('ascii_bin')->nullable();
            $table->string('code', 64)->charset('ascii')->collation('ascii_bin');
            $table->string('source_kind', 8)->charset('ascii')->collation('ascii_bin');
            $table->string('correction_type', 5)->charset('ascii')->collation('ascii_bin')->nullable();
            $table->string('basis_kind', 16)->charset('ascii')->collation('ascii_bin');
            $table->string('status', 32)->charset('ascii')->collation('ascii_bin')->default('PENDING_REVIEW');
            $table->char('source_fingerprint', 64)->charset('ascii')->collation('ascii_bin');
            $table->string('beneficiary_kind', 16)->charset('ascii')->collation('ascii_bin')->nullable();
            $table->string('beneficiary_key', 191)->charset('utf8mb4')->collation('utf8mb4_bin')->nullable();
            $table->string('recipient_reference', 191)->charset('utf8mb4')->collation('utf8mb4_bin')->nullable();
            $table->unsignedInteger('source_version');
            $table->unsignedInteger('version')->default(1);
            $table->unsignedInteger('account_version_before')->nullable();
            $table->unsignedInteger('account_version_after')->nullable();
            $table->unsignedInteger('effective_source_version')->nullable();
            $table->unsignedBigInteger('account_sequence_before')->nullable();
            $table->unsignedBigInteger('account_sequence_after')->nullable();
            $table->decimal('return_value', 20, 0);
            $table->decimal('confirmed_remaining_paid_amount', 20, 0)->nullable();
            $table->decimal('confirmed_remaining_unpaid_amount', 20, 0)->nullable();
            $table->decimal('confirmed_paid_amount', 20, 0)->nullable();
            $table->decimal('confirmed_unpaid_amount', 20, 0)->nullable();
            $table->decimal('refund_amount', 20, 0)->nullable();
            $table->decimal('debt_cancel_amount', 20, 0)->nullable();
            $table->decimal('debt_signed_amount', 20, 0)->nullable();
            $table->decimal('effective_sale_total', 20, 0)->nullable();
            $table->decimal('effective_paid_amount', 20, 0)->nullable();
            $table->decimal('effective_credit_amount', 20, 0)->nullable();
            $table->decimal('prior_refund_amount', 20, 0)->nullable();
            $table->decimal('prior_debt_cancel_amount', 20, 0)->nullable();
            $table->decimal('account_balance_before', 20, 0)->nullable();
            $table->decimal('account_balance_after', 20, 0)->nullable();
            $table->decimal('legacy_opening_amount', 20, 0)->nullable();
            $table->decimal('legacy_sale_unpaid_cap', 20, 0)->nullable();
            $table->decimal('legacy_prior_sale_debt_cancel', 20, 0)->nullable();
            $table->decimal('legacy_prior_opening_debt_cancel', 20, 0)->nullable();
            $table->json('source_manifest');
            $table->json('approval_manifest')->nullable();
            $table->json('normalized_approval')->nullable();
            $table->json('evidence_refs')->nullable();
            $table->text('reason');
            $table->text('evidence_note')->nullable();
            $table->text('legacy_evidence_note')->nullable();
            $table->dateTime('approved_at', 6)->nullable();
            $table->dateTime('posted_at', 6)->nullable();
            $table->timestamps(6);
        });
        Schema::create('refund_payout_intents', function (Blueprint $table): void {
            $table->char('id', 36)->charset('ascii')->collation('ascii_bin')->primary();
            $table->char('obligation_id', 36)->charset('ascii')->collation('ascii_bin');
            $table->char('site_id', 36)->charset('ascii')->collation('ascii_bin');
            $table->char('cash_session_id', 36)->charset('ascii')->collation('ascii_bin');
            $table->char('shift_id', 36)->charset('ascii')->collation('ascii_bin');
            $table->char('business_period_id', 36)->charset('ascii')->collation('ascii_bin');
            $table->char('cashier_id', 36)->charset('ascii')->collation('ascii_bin');
            $table->char('created_by', 36)->charset('ascii')->collation('ascii_bin');
            $table->char('create_request_result_id', 36)->charset('ascii')->collation('ascii_bin');
            $table->char('cancelled_by', 36)->charset('ascii')->collation('ascii_bin')->nullable();
            $table->char('finalized_by', 36)->charset('ascii')->collation('ascii_bin')->nullable();
            $table->char('finalize_request_result_id', 36)->charset('ascii')->collation('ascii_bin')->nullable();
            $table->char('payout_id', 36)->charset('ascii')->collation('ascii_bin')->nullable();
            $table->string('code', 64)->charset('ascii')->collation('ascii_bin');
            $table->string('status', 32)->charset('ascii')->collation('ascii_bin')->default('PENDING_CONFIRMATION');
            $table->string('beneficiary_kind', 16)->charset('ascii')->collation('ascii_bin');
            $table->string('beneficiary_key', 191)->charset('utf8mb4')->collation('utf8mb4_bin');
            $table->string('recipient_reference', 191)->charset('utf8mb4')->collation('utf8mb4_bin')->nullable();
            $table->string('delivery_reference', 191)->charset('utf8mb4')->collation('utf8mb4_bin');
            $table->decimal('amount', 20, 0);
            $table->decimal('created_reserved_before', 20, 0);
            $table->decimal('created_reserved_after', 20, 0);
            $table->decimal('finalized_reserved_before', 20, 0)->nullable();
            $table->decimal('finalized_reserved_after', 20, 0)->nullable();
            $table->unsignedInteger('version')->default(1);
            $table->unsignedInteger('created_obligation_version_before');
            $table->unsignedInteger('created_obligation_version_after');
            $table->unsignedInteger('finalized_obligation_version_before')->nullable();
            $table->unsignedInteger('finalized_obligation_version_after')->nullable();
            $table->boolean('confirmed_not_delivered')->nullable();
            $table->text('finalization_reason')->nullable();
            $table->dateTime('finalized_at', 6)->nullable();
            $table->timestamps(6);
        });
        Schema::create('refund_payouts', function (Blueprint $table): void {
            $table->char('id', 36)->charset('ascii')->collation('ascii_bin')->primary();
            $table->char('obligation_id', 36)->charset('ascii')->collation('ascii_bin');
            $table->char('payout_intent_id', 36)->charset('ascii')->collation('ascii_bin');
            $table->char('site_id', 36)->charset('ascii')->collation('ascii_bin');
            $table->char('cash_session_id', 36)->charset('ascii')->collation('ascii_bin');
            $table->char('shift_id', 36)->charset('ascii')->collation('ascii_bin');
            $table->char('business_period_id', 36)->charset('ascii')->collation('ascii_bin');
            $table->char('cashier_id', 36)->charset('ascii')->collation('ascii_bin');
            $table->char('request_result_id', 36)->charset('ascii')->collation('ascii_bin');
            $table->char('cash_event_id', 36)->charset('ascii')->collation('ascii_bin')->nullable();
            $table->string('code', 64)->charset('ascii')->collation('ascii_bin');
            $table->string('status', 32)->charset('ascii')->collation('ascii_bin')->default('POSTING');
            $table->string('method', 16)->charset('ascii')->collation('ascii_bin');
            $table->string('cash_event_type', 24)->charset('ascii')->collation('ascii_bin');
            $table->string('beneficiary_kind', 16)->charset('ascii')->collation('ascii_bin');
            $table->string('beneficiary_key', 191)->charset('utf8mb4')->collation('utf8mb4_bin');
            $table->string('recipient_reference', 191)->charset('utf8mb4')->collation('utf8mb4_bin')->nullable();
            $table->string('delivery_reference', 191)->charset('utf8mb4')->collation('utf8mb4_bin');
            $table->decimal('intent_amount', 20, 0);
            $table->decimal('amount', 20, 0);
            $table->decimal('cash_signed_amount', 20, 0);
            $table->decimal('paid_before', 20, 0);
            $table->decimal('paid_after', 20, 0);
            $table->decimal('remaining_before', 20, 0);
            $table->decimal('remaining_after', 20, 0);
            $table->decimal('reserved_before', 20, 0);
            $table->decimal('reserved_after', 20, 0);
            $table->decimal('cash_balance_before', 20, 0);
            $table->decimal('cash_balance_after', 20, 0);
            $table->unsignedInteger('obligation_version_before');
            $table->unsignedInteger('obligation_version_after');
            $table->unsignedInteger('cash_version_before');
            $table->unsignedInteger('cash_version_after');
            $table->unsignedBigInteger('cash_sequence_before');
            $table->unsignedBigInteger('cash_sequence_after');
            $table->boolean('remainder_not_delivered');
            $table->text('remainder_reason')->nullable();
            $table->dateTime('paid_at', 6);
            $table->dateTime('posted_at', 6)->nullable();
            $table->timestamps(6);
        });
        Schema::table('refund_obligations', function (Blueprint $table): void {
            $table->char('settlement_correction_id', 36)->charset('ascii')->collation('ascii_bin')->nullable();
            $table->char('return_financial_resolution_id', 36)->charset('ascii')->collation('ascii_bin')->nullable();
        });
        DB::table('refund_obligations')->where('source_type', 'CORRECTION')->update(['settlement_correction_id' => DB::raw('source_id')]);
        Schema::table('refund_obligations', function (Blueprint $table): void {
            $table->dropForeign('robl_refund_source_fk');
            $table->dropIndex('robl_refund_source_fk');
        });
        Schema::table('refund_obligations', function (Blueprint $table): void {
            $table->dropForeign('robl_header_kind_fk');
            $table->dropIndex('robl_header_kind_fk');
        });
        Schema::table('refund_obligations', function (Blueprint $table): void {
            $table->dropForeign('robl_sale_fk');
            $table->dropIndex('robl_sale_fk');
        });
        Schema::table('refund_obligations', function (Blueprint $table): void {
            $table->dropForeign('robl_approval_fk');
            $table->dropIndex('robl_approval_fk');
        });
        DB::statement('ALTER TABLE refund_obligations DROP CHECK robl_values_check');
        DB::statement('ALTER TABLE refund_obligations MODIFY receipt_kind VARCHAR(24) CHARACTER SET ascii COLLATE ascii_bin NULL, MODIFY correction_refund_source_id CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NULL');
        Schema::table('receivable_entries', fn (Blueprint $table) => $table->char('return_financial_resolution_id', 36)->charset('ascii')->collation('ascii_bin')->nullable());
        Schema::table('cash_events', fn (Blueprint $table) => $table->char('refund_payout_id', 36)->charset('ascii')->collation('ascii_bin')->nullable());
        Schema::table('return_financial_resolutions', fn (Blueprint $table) => $table->unique(['code'], 'm10_u01'));
        Schema::table('return_financial_resolutions', fn (Blueprint $table) => $table->unique(['source_kind', 'source_id'], 'm10_u02'));
        Schema::table('return_financial_resolutions', fn (Blueprint $table) => $table->unique(['sale_return_id'], 'm10_u03'));
        Schema::table('return_financial_resolutions', fn (Blueprint $table) => $table->unique(['sale_correction_id'], 'm10_u04'));
        Schema::table('return_financial_resolutions', fn (Blueprint $table) => $table->unique(['debt_entry_id'], 'm10_u05'));
        Schema::table('return_financial_resolutions', fn (Blueprint $table) => $table->unique(['refund_obligation_id'], 'm10_u06'));
        Schema::table('return_financial_resolutions', fn (Blueprint $table) => $table->unique(['create_request_result_id'], 'm10_u07'));
        Schema::table('return_financial_resolutions', fn (Blueprint $table) => $table->unique(['approve_request_result_id'], 'm10_u08'));
        Schema::table('refund_payout_intents', fn (Blueprint $table) => $table->unique(['code'], 'm10_u09'));
        Schema::table('refund_payout_intents', fn (Blueprint $table) => $table->unique(['payout_id'], 'm10_u10'));
        Schema::table('refund_payout_intents', fn (Blueprint $table) => $table->unique(['create_request_result_id'], 'm10_u11'));
        Schema::table('refund_payout_intents', fn (Blueprint $table) => $table->unique(['finalize_request_result_id'], 'm10_u12'));
        Schema::table('refund_payouts', fn (Blueprint $table) => $table->unique(['code'], 'm10_u13'));
        Schema::table('refund_payouts', fn (Blueprint $table) => $table->unique(['payout_intent_id'], 'm10_u14'));
        Schema::table('refund_payouts', fn (Blueprint $table) => $table->unique(['cash_event_id'], 'm10_u15'));
        Schema::table('refund_payouts', fn (Blueprint $table) => $table->unique(['request_result_id'], 'm10_u16'));
        Schema::table('refund_obligations', fn (Blueprint $table) => $table->unique(['return_financial_resolution_id'], 'm10_u17'));
        Schema::table('refund_obligations', fn (Blueprint $table) => $table->unique(['id', 'site_id', 'beneficiary_kind', 'beneficiary_key'], 'm10_u18'));
        Schema::table('refund_obligations', fn (Blueprint $table) => $table->unique(['id', 'return_financial_resolution_id', 'sale_id', 'site_id', 'beneficiary_kind', 'beneficiary_key', 'approved_amount'], 'm10_u19'));
        Schema::table('receivable_entries', fn (Blueprint $table) => $table->unique(['id', 'return_financial_resolution_id', 'account_id', 'customer_id', 'site_id', 'shift_id', 'business_period_id', 'signed_amount', 'actor_id'], 'm10_u20'));
        Schema::table('cash_events', fn (Blueprint $table) => $table->unique(['id', 'refund_payout_id', 'cash_session_id', 'site_id', 'shift_id', 'business_period_id', 'signed_amount', 'actor_id', 'event_type'], 'm10_u21'));
        Schema::table('sale_returns', fn (Blueprint $table) => $table->unique(['id', 'sale_id', 'site_id', 'shift_id', 'business_period_id', 'version'], 'm10_u22'));
        Schema::table('sale_corrections', fn (Blueprint $table) => $table->unique(['id', 'sale_id', 'site_id', 'shift_id', 'business_period_id', 'version', 'type'], 'm10_u23'));
        Schema::table('sale_settlement_snapshots', fn (Blueprint $table) => $table->unique(['id', 'sale_id', 'site_id'], 'm10_u24'));
        Schema::table('refund_payouts', fn (Blueprint $table) => $table->unique(['id', 'payout_intent_id', 'obligation_id', 'site_id', 'cash_session_id', 'shift_id', 'business_period_id', 'intent_amount', 'beneficiary_kind', 'beneficiary_key', 'cashier_id', 'delivery_reference'], 'm10_u25'));
        Schema::table('refund_payout_intents', fn (Blueprint $table) => $table->unique(['id', 'obligation_id', 'site_id', 'cash_session_id', 'shift_id', 'business_period_id', 'amount', 'beneficiary_kind', 'beneficiary_key', 'cashier_id', 'delivery_reference'], 'm10_u26'));
        Schema::table('return_financial_resolutions', fn (Blueprint $table) => $table->unique(['id', 'sale_id', 'site_id', 'beneficiary_kind', 'beneficiary_key', 'refund_amount'], 'm10_u27'));
        Schema::table('return_financial_resolutions', fn (Blueprint $table) => $table->unique(['id', 'site_id', 'approved_by', 'approve_request_result_id'], 'm10_u28'));
        Schema::table('return_financial_resolutions', fn (Blueprint $table) => $table->unique(['id', 'account_id', 'customer_id', 'site_id', 'posting_shift_id', 'posting_period_id', 'debt_signed_amount', 'approved_by'], 'm10_u29'));
        Schema::table('refund_payouts', fn (Blueprint $table) => $table->unique(['id', 'cash_session_id', 'site_id', 'shift_id', 'business_period_id', 'cash_signed_amount', 'cashier_id'], 'm10_u30'));
        Schema::table('return_financial_resolutions', function (Blueprint $table): void {
            $table->index(['sale_return_id', 'sale_id', 'site_id', 'source_shift_id', 'source_period_id', 'source_version'], 'm10_i01');
            $table->foreign(['sale_return_id', 'sale_id', 'site_id', 'source_shift_id', 'source_period_id', 'source_version'], 'm10_fk01')->references(['id', 'sale_id', 'site_id', 'shift_id', 'business_period_id', 'version'])->on('sale_returns')->restrictOnDelete()->restrictOnUpdate();
        });
        Schema::table('return_financial_resolutions', function (Blueprint $table): void {
            $table->index(['sale_correction_id', 'sale_id', 'site_id', 'source_shift_id', 'source_period_id', 'source_version', 'correction_type'], 'm10_i02');
            $table->foreign(['sale_correction_id', 'sale_id', 'site_id', 'source_shift_id', 'source_period_id', 'source_version', 'correction_type'], 'm10_fk02')->references(['id', 'sale_id', 'site_id', 'shift_id', 'business_period_id', 'version', 'type'])->on('sale_corrections')->restrictOnDelete()->restrictOnUpdate();
        });
        Schema::table('return_financial_resolutions', function (Blueprint $table): void {
            $table->index(['account_id', 'customer_id', 'site_id'], 'm10_i03');
            $table->foreign(['account_id', 'customer_id', 'site_id'], 'm10_fk03')->references(['id', 'customer_id', 'site_id'])->on('customer_site_accounts')->restrictOnDelete()->restrictOnUpdate();
        });
        Schema::table('return_financial_resolutions', function (Blueprint $table): void {
            $table->index(['opening_receivable_id', 'account_id', 'customer_id', 'site_id'], 'm10_i04');
            $table->foreign(['opening_receivable_id', 'account_id', 'customer_id', 'site_id'], 'm10_fk04')->references(['id', 'account_id', 'customer_id', 'site_id'])->on('opening_receivables')->restrictOnDelete()->restrictOnUpdate();
        });
        Schema::table('return_financial_resolutions', function (Blueprint $table): void {
            $table->index(['posting_cash_session_id', 'site_id', 'posting_shift_id', 'posting_period_id'], 'm10_i05');
            $table->foreign(['posting_cash_session_id', 'site_id', 'posting_shift_id', 'posting_period_id'], 'm10_fk05')->references(['id', 'site_id', 'shift_id', 'business_period_id'])->on('cash_sessions')->restrictOnDelete()->restrictOnUpdate();
        });
        Schema::table('return_financial_resolutions', function (Blueprint $table): void {
            $table->index(['sale_settlement_snapshot_id', 'sale_id', 'site_id'], 'm10_i06');
            $table->foreign(['sale_settlement_snapshot_id', 'sale_id', 'site_id'], 'm10_fk06')->references(['id', 'sale_id', 'site_id'])->on('sale_settlement_snapshots')->restrictOnDelete()->restrictOnUpdate();
        });
        Schema::table('return_financial_resolutions', function (Blueprint $table): void {
            $table->index(['sale_id', 'payment_receipt_id', 'site_id'], 'm10_i07');
            $table->foreign(['sale_id', 'payment_receipt_id', 'site_id'], 'm10_fk07')->references(['sale_id', 'id', 'site_id'])->on('payment_receipts')->restrictOnDelete()->restrictOnUpdate();
        });
        Schema::table('return_financial_resolutions', function (Blueprint $table): void {
            $table->index(['debt_entry_id', 'id', 'account_id', 'customer_id', 'site_id', 'posting_shift_id', 'posting_period_id', 'debt_signed_amount', 'approved_by'], 'm10_i08');
            $table->foreign(['debt_entry_id', 'id', 'account_id', 'customer_id', 'site_id', 'posting_shift_id', 'posting_period_id', 'debt_signed_amount', 'approved_by'], 'm10_fk08')->references(['id', 'return_financial_resolution_id', 'account_id', 'customer_id', 'site_id', 'shift_id', 'business_period_id', 'signed_amount', 'actor_id'])->on('receivable_entries')->restrictOnDelete()->restrictOnUpdate();
        });
        Schema::table('return_financial_resolutions', function (Blueprint $table): void {
            $table->index(['refund_obligation_id', 'id', 'sale_id', 'site_id', 'beneficiary_kind', 'beneficiary_key', 'refund_amount'], 'm10_i09');
            $table->foreign(['refund_obligation_id', 'id', 'sale_id', 'site_id', 'beneficiary_kind', 'beneficiary_key', 'refund_amount'], 'm10_fk09')->references(['id', 'return_financial_resolution_id', 'sale_id', 'site_id', 'beneficiary_kind', 'beneficiary_key', 'approved_amount'])->on('refund_obligations')->restrictOnDelete()->restrictOnUpdate();
        });
        Schema::table('return_financial_resolutions', function (Blueprint $table): void {
            $table->index(['created_by'], 'm10_i10');
            $table->foreign(['created_by'], 'm10_fk10')->references(['id'])->on('users')->restrictOnDelete()->restrictOnUpdate();
        });
        Schema::table('return_financial_resolutions', function (Blueprint $table): void {
            $table->index(['create_request_result_id'], 'm10_i11');
            $table->foreign(['create_request_result_id'], 'm10_fk11')->references(['id'])->on('request_results')->restrictOnDelete()->restrictOnUpdate();
        });
        Schema::table('return_financial_resolutions', function (Blueprint $table): void {
            $table->index(['approved_by'], 'm10_i12');
            $table->foreign(['approved_by'], 'm10_fk12')->references(['id'])->on('users')->restrictOnDelete()->restrictOnUpdate();
        });
        Schema::table('return_financial_resolutions', function (Blueprint $table): void {
            $table->index(['approve_request_result_id'], 'm10_i13');
            $table->foreign(['approve_request_result_id'], 'm10_fk13')->references(['id'])->on('request_results')->restrictOnDelete()->restrictOnUpdate();
        });
        Schema::table('refund_payout_intents', function (Blueprint $table): void {
            $table->index(['obligation_id', 'site_id', 'beneficiary_kind', 'beneficiary_key'], 'm10_i14');
            $table->foreign(['obligation_id', 'site_id', 'beneficiary_kind', 'beneficiary_key'], 'm10_fk14')->references(['id', 'site_id', 'beneficiary_kind', 'beneficiary_key'])->on('refund_obligations')->restrictOnDelete()->restrictOnUpdate();
        });
        Schema::table('refund_payout_intents', function (Blueprint $table): void {
            $table->index(['cash_session_id', 'site_id', 'shift_id', 'business_period_id'], 'm10_i15');
            $table->foreign(['cash_session_id', 'site_id', 'shift_id', 'business_period_id'], 'm10_fk15')->references(['id', 'site_id', 'shift_id', 'business_period_id'])->on('cash_sessions')->restrictOnDelete()->restrictOnUpdate();
        });
        Schema::table('refund_payout_intents', function (Blueprint $table): void {
            $table->index(['payout_id', 'id', 'obligation_id', 'site_id', 'cash_session_id', 'shift_id', 'business_period_id', 'amount', 'beneficiary_kind', 'beneficiary_key', 'cashier_id', 'delivery_reference'], 'm10_i16');
            $table->foreign(['payout_id', 'id', 'obligation_id', 'site_id', 'cash_session_id', 'shift_id', 'business_period_id', 'amount', 'beneficiary_kind', 'beneficiary_key', 'cashier_id', 'delivery_reference'], 'm10_fk16')->references(['id', 'payout_intent_id', 'obligation_id', 'site_id', 'cash_session_id', 'shift_id', 'business_period_id', 'intent_amount', 'beneficiary_kind', 'beneficiary_key', 'cashier_id', 'delivery_reference'])->on('refund_payouts')->restrictOnDelete()->restrictOnUpdate();
        });
        Schema::table('refund_payout_intents', function (Blueprint $table): void {
            $table->index(['cashier_id'], 'm10_i17');
            $table->foreign(['cashier_id'], 'm10_fk17')->references(['id'])->on('users')->restrictOnDelete()->restrictOnUpdate();
        });
        Schema::table('refund_payout_intents', function (Blueprint $table): void {
            $table->index(['created_by'], 'm10_i18');
            $table->foreign(['created_by'], 'm10_fk18')->references(['id'])->on('users')->restrictOnDelete()->restrictOnUpdate();
        });
        Schema::table('refund_payout_intents', function (Blueprint $table): void {
            $table->index(['create_request_result_id'], 'm10_i19');
            $table->foreign(['create_request_result_id'], 'm10_fk19')->references(['id'])->on('request_results')->restrictOnDelete()->restrictOnUpdate();
        });
        Schema::table('refund_payout_intents', function (Blueprint $table): void {
            $table->index(['cancelled_by'], 'm10_i20');
            $table->foreign(['cancelled_by'], 'm10_fk20')->references(['id'])->on('users')->restrictOnDelete()->restrictOnUpdate();
        });
        Schema::table('refund_payout_intents', function (Blueprint $table): void {
            $table->index(['finalized_by'], 'm10_i21');
            $table->foreign(['finalized_by'], 'm10_fk21')->references(['id'])->on('users')->restrictOnDelete()->restrictOnUpdate();
        });
        Schema::table('refund_payout_intents', function (Blueprint $table): void {
            $table->index(['finalize_request_result_id'], 'm10_i22');
            $table->foreign(['finalize_request_result_id'], 'm10_fk22')->references(['id'])->on('request_results')->restrictOnDelete()->restrictOnUpdate();
        });
        Schema::table('refund_payouts', function (Blueprint $table): void {
            $table->index(['payout_intent_id', 'obligation_id', 'site_id', 'cash_session_id', 'shift_id', 'business_period_id', 'intent_amount', 'beneficiary_kind', 'beneficiary_key', 'cashier_id', 'delivery_reference'], 'm10_i23');
            $table->foreign(['payout_intent_id', 'obligation_id', 'site_id', 'cash_session_id', 'shift_id', 'business_period_id', 'intent_amount', 'beneficiary_kind', 'beneficiary_key', 'cashier_id', 'delivery_reference'], 'm10_fk23')->references(['id', 'obligation_id', 'site_id', 'cash_session_id', 'shift_id', 'business_period_id', 'amount', 'beneficiary_kind', 'beneficiary_key', 'cashier_id', 'delivery_reference'])->on('refund_payout_intents')->restrictOnDelete()->restrictOnUpdate();
        });
        Schema::table('refund_payouts', function (Blueprint $table): void {
            $table->index(['cash_event_id', 'id', 'cash_session_id', 'site_id', 'shift_id', 'business_period_id', 'cash_signed_amount', 'cashier_id', 'cash_event_type'], 'm10_i24');
            $table->foreign(['cash_event_id', 'id', 'cash_session_id', 'site_id', 'shift_id', 'business_period_id', 'cash_signed_amount', 'cashier_id', 'cash_event_type'], 'm10_fk24')->references(['id', 'refund_payout_id', 'cash_session_id', 'site_id', 'shift_id', 'business_period_id', 'signed_amount', 'actor_id', 'event_type'])->on('cash_events')->restrictOnDelete()->restrictOnUpdate();
        });
        Schema::table('refund_payouts', function (Blueprint $table): void {
            $table->index(['cashier_id'], 'm10_i25');
            $table->foreign(['cashier_id'], 'm10_fk25')->references(['id'])->on('users')->restrictOnDelete()->restrictOnUpdate();
        });
        Schema::table('refund_payouts', function (Blueprint $table): void {
            $table->index(['request_result_id'], 'm10_i26');
            $table->foreign(['request_result_id'], 'm10_fk26')->references(['id'])->on('request_results')->restrictOnDelete()->restrictOnUpdate();
        });
        Schema::table('refund_obligations', function (Blueprint $table): void {
            $table->index(['correction_refund_source_id', 'settlement_correction_id', 'site_id', 'beneficiary_kind', 'beneficiary_key', 'approved_amount'], 'm10_i27');
            $table->foreign(['correction_refund_source_id', 'settlement_correction_id', 'site_id', 'beneficiary_kind', 'beneficiary_key', 'approved_amount'], 'm10_fk27')->references(['id', 'correction_id', 'site_id', 'beneficiary_kind', 'beneficiary_key', 'amount'])->on('correction_refund_sources')->restrictOnDelete()->restrictOnUpdate();
        });
        Schema::table('refund_obligations', function (Blueprint $table): void {
            $table->index(['settlement_correction_id', 'site_id', 'receipt_kind'], 'm10_i28');
            $table->foreign(['settlement_correction_id', 'site_id', 'receipt_kind'], 'm10_fk28')->references(['id', 'site_id', 'receipt_kind'])->on('settlement_corrections')->restrictOnDelete()->restrictOnUpdate();
        });
        Schema::table('refund_obligations', function (Blueprint $table): void {
            $table->index(['settlement_correction_id', 'sale_id', 'site_id'], 'm10_i29');
            $table->foreign(['settlement_correction_id', 'sale_id', 'site_id'], 'm10_fk29')->references(['id', 'sale_id', 'site_id'])->on('settlement_corrections')->restrictOnDelete()->restrictOnUpdate();
        });
        Schema::table('refund_obligations', function (Blueprint $table): void {
            $table->index(['settlement_correction_id', 'site_id', 'approved_by', 'request_result_id'], 'm10_i30');
            $table->foreign(['settlement_correction_id', 'site_id', 'approved_by', 'request_result_id'], 'm10_fk30')->references(['id', 'site_id', 'approved_by', 'approve_request_result_id'])->on('settlement_corrections')->restrictOnDelete()->restrictOnUpdate();
        });
        Schema::table('refund_obligations', function (Blueprint $table): void {
            $table->index(['return_financial_resolution_id', 'sale_id', 'site_id', 'beneficiary_kind', 'beneficiary_key', 'approved_amount'], 'm10_i31');
            $table->foreign(['return_financial_resolution_id', 'sale_id', 'site_id', 'beneficiary_kind', 'beneficiary_key', 'approved_amount'], 'm10_fk31')->references(['id', 'sale_id', 'site_id', 'beneficiary_kind', 'beneficiary_key', 'refund_amount'])->on('return_financial_resolutions')->restrictOnDelete()->restrictOnUpdate();
        });
        Schema::table('refund_obligations', function (Blueprint $table): void {
            $table->index(['return_financial_resolution_id', 'site_id', 'approved_by', 'request_result_id'], 'm10_i32');
            $table->foreign(['return_financial_resolution_id', 'site_id', 'approved_by', 'request_result_id'], 'm10_fk32')->references(['id', 'site_id', 'approved_by', 'approve_request_result_id'])->on('return_financial_resolutions')->restrictOnDelete()->restrictOnUpdate();
        });
        Schema::table('receivable_entries', function (Blueprint $table): void {
            $table->index(['return_financial_resolution_id', 'account_id', 'customer_id', 'site_id', 'shift_id', 'business_period_id', 'signed_amount', 'actor_id'], 'm10_i33');
            $table->foreign(['return_financial_resolution_id', 'account_id', 'customer_id', 'site_id', 'shift_id', 'business_period_id', 'signed_amount', 'actor_id'], 'm10_fk33')->references(['id', 'account_id', 'customer_id', 'site_id', 'posting_shift_id', 'posting_period_id', 'debt_signed_amount', 'approved_by'])->on('return_financial_resolutions')->restrictOnDelete()->restrictOnUpdate();
        });
        Schema::table('cash_events', function (Blueprint $table): void {
            $table->index(['refund_payout_id', 'cash_session_id', 'site_id', 'shift_id', 'business_period_id', 'signed_amount', 'actor_id'], 'm10_i34');
            $table->foreign(['refund_payout_id', 'cash_session_id', 'site_id', 'shift_id', 'business_period_id', 'signed_amount', 'actor_id'], 'm10_fk34')->references(['id', 'cash_session_id', 'site_id', 'shift_id', 'business_period_id', 'cash_signed_amount', 'cashier_id'])->on('refund_payouts')->restrictOnDelete()->restrictOnUpdate();
        });
        $this->check('return_financial_resolutions', 'rfr_identity_check', 'CHAR_LENGTH(TRIM(code))>0 AND CHAR_LENGTH(TRIM(reason))>0 AND source_version>=1 AND source_fingerprint REGEXP \'^[0-9a-f]{64}$\' AND JSON_TYPE(source_manifest)=\'OBJECT\' AND return_value>=0 AND ((source_kind=\'RETURN\' AND sale_return_id IS NOT NULL AND source_id=sale_return_id AND sale_correction_id IS NULL AND correction_type IS NULL) OR (source_kind=\'VOID\' AND sale_correction_id IS NOT NULL AND source_id=sale_correction_id AND sale_return_id IS NULL AND correction_type IS NOT NULL AND correction_type=\'VOID\')) AND ((basis_kind=\'CHECKOUT\' AND sale_settlement_snapshot_id IS NOT NULL) OR (basis_kind=\'LEGACY\' AND sale_settlement_snapshot_id IS NULL AND payment_receipt_id IS NULL))');
        $this->check('return_financial_resolutions', 'rfr_phase_check', '((status=\'PENDING_REVIEW\' AND version=1 AND posting_shift_id IS NULL AND posting_period_id IS NULL AND posting_cash_session_id IS NULL AND approved_by IS NULL AND approve_request_result_id IS NULL AND approved_at IS NULL AND approval_manifest IS NULL AND normalized_approval IS NULL AND evidence_refs IS NULL AND evidence_note IS NULL AND confirmed_remaining_paid_amount IS NULL AND confirmed_remaining_unpaid_amount IS NULL AND confirmed_paid_amount IS NULL AND confirmed_unpaid_amount IS NULL AND refund_amount IS NULL AND debt_cancel_amount IS NULL AND effective_sale_total IS NULL AND prior_refund_amount IS NULL AND prior_debt_cancel_amount IS NULL AND posted_at IS NULL AND debt_entry_id IS NULL AND refund_obligation_id IS NULL AND debt_signed_amount IS NULL AND effective_paid_amount IS NULL AND effective_credit_amount IS NULL AND account_balance_before IS NULL AND account_balance_after IS NULL AND account_version_before IS NULL AND account_version_after IS NULL AND account_sequence_before IS NULL AND account_sequence_after IS NULL AND effective_source_version IS NULL AND legacy_opening_amount IS NULL AND legacy_sale_unpaid_cap IS NULL AND legacy_prior_sale_debt_cancel IS NULL AND legacy_prior_opening_debt_cancel IS NULL AND opening_receivable_id IS NULL AND legacy_evidence_note IS NULL AND beneficiary_kind IS NULL AND beneficiary_key IS NULL AND recipient_reference IS NULL) OR (status IN (\'POSTING\',\'APPROVED_PENDING_PAYOUT\',\'SETTLED\') AND posting_shift_id IS NOT NULL AND posting_period_id IS NOT NULL AND posting_cash_session_id IS NOT NULL AND approved_by IS NOT NULL AND approve_request_result_id IS NOT NULL AND approved_at IS NOT NULL AND approval_manifest IS NOT NULL AND normalized_approval IS NOT NULL AND evidence_refs IS NOT NULL AND evidence_note IS NOT NULL AND confirmed_remaining_paid_amount IS NOT NULL AND confirmed_remaining_unpaid_amount IS NOT NULL AND confirmed_paid_amount IS NOT NULL AND confirmed_unpaid_amount IS NOT NULL AND refund_amount IS NOT NULL AND debt_cancel_amount IS NOT NULL AND effective_sale_total IS NOT NULL AND prior_refund_amount IS NOT NULL AND prior_debt_cancel_amount IS NOT NULL AND JSON_TYPE(approval_manifest)=\'OBJECT\' AND JSON_TYPE(normalized_approval)=\'OBJECT\' AND JSON_TYPE(evidence_refs)=\'ARRAY\' AND CHAR_LENGTH(TRIM(evidence_note))>0 AND ((status=\'POSTING\' AND version=1 AND posted_at IS NULL) OR (version=2 AND posted_at IS NOT NULL AND ((refund_amount>0 AND status=\'APPROVED_PENDING_PAYOUT\' AND refund_obligation_id IS NOT NULL) OR (refund_amount=0 AND status=\'SETTLED\' AND refund_obligation_id IS NULL)) AND ((debt_cancel_amount>0 AND debt_entry_id IS NOT NULL) OR (debt_cancel_amount=0 AND debt_entry_id IS NULL))))))');
        $this->check('return_financial_resolutions', 'rfr_money_check', 'status=\'PENDING_REVIEW\' OR (confirmed_remaining_paid_amount>=0 AND confirmed_remaining_unpaid_amount>=0 AND confirmed_paid_amount>=0 AND confirmed_unpaid_amount>=0 AND refund_amount=confirmed_paid_amount AND debt_cancel_amount=confirmed_unpaid_amount AND refund_amount+debt_cancel_amount=return_value AND effective_sale_total>=0 AND prior_refund_amount>=0 AND prior_debt_cancel_amount>=0 AND confirmed_remaining_paid_amount+confirmed_remaining_unpaid_amount=effective_sale_total-prior_refund_amount-prior_debt_cancel_amount AND refund_amount<=confirmed_remaining_paid_amount AND debt_cancel_amount<=confirmed_remaining_unpaid_amount AND ((basis_kind=\'CHECKOUT\' AND effective_paid_amount IS NOT NULL AND effective_credit_amount IS NOT NULL AND effective_paid_amount>=0 AND effective_credit_amount>=0 AND effective_paid_amount+effective_credit_amount=effective_sale_total AND prior_debt_cancel_amount+debt_cancel_amount<=effective_credit_amount AND confirmed_remaining_unpaid_amount<=effective_credit_amount-prior_debt_cancel_amount AND confirmed_remaining_paid_amount>=GREATEST(0,effective_paid_amount-prior_refund_amount)) OR (basis_kind=\'LEGACY\' AND effective_paid_amount IS NULL AND effective_credit_amount IS NULL)))');
        $this->check('return_financial_resolutions', 'rfr_account_check', 'status=\'PENDING_REVIEW\' OR ((debt_cancel_amount=0 AND debt_entry_id IS NULL AND account_balance_before IS NULL AND account_balance_after IS NULL AND account_version_before IS NULL AND account_version_after IS NULL AND account_sequence_before IS NULL AND account_sequence_after IS NULL AND debt_signed_amount IS NULL) OR (debt_cancel_amount>0 AND account_id IS NOT NULL AND customer_id IS NOT NULL AND account_balance_before IS NOT NULL AND account_balance_after IS NOT NULL AND account_version_before IS NOT NULL AND account_version_after IS NOT NULL AND account_sequence_before IS NOT NULL AND account_sequence_after IS NOT NULL AND debt_signed_amount IS NOT NULL AND debt_signed_amount=-debt_cancel_amount AND account_balance_before>=debt_cancel_amount AND account_balance_after=account_balance_before-debt_cancel_amount AND account_balance_after>=0 AND account_version_before>=1 AND account_version_before<4294967295 AND account_version_after=account_version_before+1 AND account_sequence_before<18446744073709551615 AND account_sequence_after>account_sequence_before AND account_sequence_after-account_sequence_before=1))');
        $this->check('return_financial_resolutions', 'rfr_legacy_check', 'status=\'PENDING_REVIEW\' OR ((basis_kind=\'LEGACY\' AND debt_cancel_amount>0 AND opening_receivable_id IS NOT NULL AND legacy_opening_amount IS NOT NULL AND legacy_sale_unpaid_cap IS NOT NULL AND legacy_prior_sale_debt_cancel IS NOT NULL AND legacy_prior_opening_debt_cancel IS NOT NULL AND legacy_evidence_note IS NOT NULL AND CHAR_LENGTH(TRIM(legacy_evidence_note))>0 AND legacy_opening_amount>=0 AND legacy_sale_unpaid_cap>=0 AND legacy_prior_sale_debt_cancel>=0 AND legacy_prior_opening_debt_cancel>=0 AND legacy_prior_sale_debt_cancel+debt_cancel_amount<=legacy_sale_unpaid_cap AND legacy_prior_opening_debt_cancel+debt_cancel_amount<=legacy_opening_amount) OR ((basis_kind<>\'LEGACY\' OR debt_cancel_amount=0) AND opening_receivable_id IS NULL AND legacy_opening_amount IS NULL AND legacy_sale_unpaid_cap IS NULL AND legacy_prior_sale_debt_cancel IS NULL AND legacy_prior_opening_debt_cancel IS NULL AND legacy_evidence_note IS NULL))');
        $this->check('return_financial_resolutions', 'rfr_beneficiary_check', 'status=\'PENDING_REVIEW\' OR ((refund_amount>0 AND beneficiary_kind IS NOT NULL AND beneficiary_key IS NOT NULL AND ((beneficiary_kind=\'CUSTOMER\' AND customer_id IS NOT NULL AND beneficiary_key=customer_id AND recipient_reference IS NULL) OR (beneficiary_kind=\'REFERENCE\' AND customer_id IS NULL AND recipient_reference IS NOT NULL AND CHAR_LENGTH(TRIM(recipient_reference))>0 AND beneficiary_key=recipient_reference))) OR (refund_amount=0 AND beneficiary_kind IS NULL AND beneficiary_key IS NULL AND recipient_reference IS NULL AND refund_obligation_id IS NULL))');
        $this->check('refund_payout_intents', 'rpi_values_check', 'CHAR_LENGTH(TRIM(code))>0 AND CHAR_LENGTH(TRIM(delivery_reference))>0 AND amount>0 AND created_by=cashier_id AND created_obligation_version_before>=1 AND created_obligation_version_before<4294967295 AND created_obligation_version_after=created_obligation_version_before+1 AND created_reserved_before>=0 AND created_reserved_after=created_reserved_before+amount AND beneficiary_kind IN (\'CUSTOMER\',\'REFERENCE\') AND ((beneficiary_kind=\'CUSTOMER\' AND recipient_reference IS NULL) OR (beneficiary_kind=\'REFERENCE\' AND recipient_reference IS NOT NULL AND CHAR_LENGTH(TRIM(recipient_reference))>0 AND beneficiary_key=recipient_reference))');
        $this->check('refund_payout_intents', 'rpi_phase_check', '((status=\'PENDING_CONFIRMATION\' AND version=1 AND finalized_by IS NULL AND finalize_request_result_id IS NULL AND finalized_at IS NULL AND finalized_obligation_version_before IS NULL AND finalized_obligation_version_after IS NULL AND finalized_reserved_before IS NULL AND finalized_reserved_after IS NULL AND payout_id IS NULL AND cancelled_by IS NULL AND confirmed_not_delivered IS NULL AND finalization_reason IS NULL) OR (status IN (\'POSTED\',\'CANCELLED\') AND version=2 AND finalized_by IS NOT NULL AND finalize_request_result_id IS NOT NULL AND finalized_at IS NOT NULL AND finalized_obligation_version_before IS NOT NULL AND finalized_obligation_version_after IS NOT NULL AND finalized_reserved_before IS NOT NULL AND finalized_reserved_after IS NOT NULL AND finalized_obligation_version_before>=1 AND finalized_obligation_version_before<4294967295 AND finalized_obligation_version_after=finalized_obligation_version_before+1 AND finalized_reserved_before>=amount AND finalized_reserved_after=finalized_reserved_before-amount AND ((status=\'POSTED\' AND payout_id IS NOT NULL AND finalized_by=cashier_id AND cancelled_by IS NULL AND confirmed_not_delivered IS NULL AND finalization_reason IS NULL) OR (status=\'CANCELLED\' AND payout_id IS NULL AND cancelled_by IS NOT NULL AND cancelled_by=finalized_by AND confirmed_not_delivered IS NOT NULL AND confirmed_not_delivered=1 AND finalization_reason IS NOT NULL AND CHAR_LENGTH(TRIM(finalization_reason))>0))))');
        $this->check('refund_payouts', 'rpay_values_check', 'CHAR_LENGTH(TRIM(code))>0 AND CHAR_LENGTH(TRIM(delivery_reference))>0 AND method=\'CASH\' AND cash_event_type=\'REFUND_PAYOUT\' AND amount>0 AND amount<=intent_amount AND cash_signed_amount=-amount AND paid_before>=0 AND paid_after=paid_before+amount AND remaining_before>=amount AND remaining_after=remaining_before-amount AND reserved_before>=intent_amount AND reserved_after=reserved_before-intent_amount AND cash_balance_before>=amount AND cash_balance_after=cash_balance_before-amount AND obligation_version_before>=1 AND obligation_version_before<4294967295 AND obligation_version_after=obligation_version_before+1 AND cash_version_before>=1 AND cash_version_before<4294967295 AND cash_version_after=cash_version_before+1 AND cash_sequence_before<18446744073709551615 AND cash_sequence_after>cash_sequence_before AND cash_sequence_after-cash_sequence_before=1 AND ((amount=intent_amount AND remainder_not_delivered=0 AND remainder_reason IS NULL) OR (amount<intent_amount AND remainder_not_delivered=1 AND remainder_reason IS NOT NULL AND CHAR_LENGTH(TRIM(remainder_reason))>0)) AND beneficiary_kind IN (\'CUSTOMER\',\'REFERENCE\') AND ((beneficiary_kind=\'CUSTOMER\' AND recipient_reference IS NULL) OR (beneficiary_kind=\'REFERENCE\' AND recipient_reference IS NOT NULL AND CHAR_LENGTH(TRIM(recipient_reference))>0 AND beneficiary_key=recipient_reference))');
        $this->check('refund_payouts', 'rpay_phase_check', '((status=\'POSTING\' AND cash_event_id IS NULL AND posted_at IS NULL) OR (status=\'POSTED\' AND cash_event_id IS NOT NULL AND posted_at IS NOT NULL))');
        $this->check('refund_obligations', 'robl_values_check', self::NEW_OBLIGATION);
        $this->replaceLedgerChecks(false);
    }

    public function down(): void
    {
        // Every business-history guard runs before the first destructive DDL.
        foreach (self::TABLES as $table) {
            if (DB::table($table)->exists()) {
                throw new RuntimeException('Refuse M10 downgrade with return/refund/intent history; restore the verified checkpoint.');
            }
        }
        if (DB::table('refund_obligations')->where('source_type', '<>', 'CORRECTION')->orWhereNotNull('return_financial_resolution_id')
            ->orWhere('paid_amount', '<>', 0)->orWhere('reserved_amount', '<>', 0)->orWhere('version', '<>', 1)
            ->orWhereColumn('remaining_amount', '<>', 'approved_amount')->orWhereNull('settlement_correction_id')
            ->orWhereColumn('settlement_correction_id', '<>', 'source_id')->exists()
            || DB::table('receivable_entries')->whereNotNull('return_financial_resolution_id')->orWhere('entry_type', 'RETURN_DEBT_CANCEL')->orWhere('source_type', 'RETURN_FINANCIAL_RESOLUTION')->exists()
            || DB::table('cash_events')->whereNotNull('refund_payout_id')->orWhere('event_type', 'REFUND_PAYOUT')->orWhere('source_type', 'REFUND_PAYOUT')->exists()) {
            throw new RuntimeException('Refuse M10 downgrade with money progression or typed return/payout history.');
        }
        Schema::table('cash_events', function (Blueprint $table): void {
            $table->dropForeign('m10_fk34');
            $table->dropIndex('m10_i34');
        });
        Schema::table('receivable_entries', function (Blueprint $table): void {
            $table->dropForeign('m10_fk33');
            $table->dropIndex('m10_i33');
        });
        Schema::table('refund_obligations', function (Blueprint $table): void {
            $table->dropForeign('m10_fk32');
            $table->dropIndex('m10_i32');
        });
        Schema::table('refund_obligations', function (Blueprint $table): void {
            $table->dropForeign('m10_fk31');
            $table->dropIndex('m10_i31');
        });
        Schema::table('refund_obligations', function (Blueprint $table): void {
            $table->dropForeign('m10_fk30');
            $table->dropIndex('m10_i30');
        });
        Schema::table('refund_obligations', function (Blueprint $table): void {
            $table->dropForeign('m10_fk29');
            $table->dropIndex('m10_i29');
        });
        Schema::table('refund_obligations', function (Blueprint $table): void {
            $table->dropForeign('m10_fk28');
            $table->dropIndex('m10_i28');
        });
        Schema::table('refund_obligations', function (Blueprint $table): void {
            $table->dropForeign('m10_fk27');
            $table->dropIndex('m10_i27');
        });
        Schema::table('refund_payouts', function (Blueprint $table): void {
            $table->dropForeign('m10_fk26');
            $table->dropIndex('m10_i26');
        });
        Schema::table('refund_payouts', function (Blueprint $table): void {
            $table->dropForeign('m10_fk25');
            $table->dropIndex('m10_i25');
        });
        Schema::table('refund_payouts', function (Blueprint $table): void {
            $table->dropForeign('m10_fk24');
            $table->dropIndex('m10_i24');
        });
        Schema::table('refund_payouts', function (Blueprint $table): void {
            $table->dropForeign('m10_fk23');
            $table->dropIndex('m10_i23');
        });
        Schema::table('refund_payout_intents', function (Blueprint $table): void {
            $table->dropForeign('m10_fk22');
            $table->dropIndex('m10_i22');
        });
        Schema::table('refund_payout_intents', function (Blueprint $table): void {
            $table->dropForeign('m10_fk21');
            $table->dropIndex('m10_i21');
        });
        Schema::table('refund_payout_intents', function (Blueprint $table): void {
            $table->dropForeign('m10_fk20');
            $table->dropIndex('m10_i20');
        });
        Schema::table('refund_payout_intents', function (Blueprint $table): void {
            $table->dropForeign('m10_fk19');
            $table->dropIndex('m10_i19');
        });
        Schema::table('refund_payout_intents', function (Blueprint $table): void {
            $table->dropForeign('m10_fk18');
            $table->dropIndex('m10_i18');
        });
        Schema::table('refund_payout_intents', function (Blueprint $table): void {
            $table->dropForeign('m10_fk17');
            $table->dropIndex('m10_i17');
        });
        Schema::table('refund_payout_intents', function (Blueprint $table): void {
            $table->dropForeign('m10_fk16');
            $table->dropIndex('m10_i16');
        });
        Schema::table('refund_payout_intents', function (Blueprint $table): void {
            $table->dropForeign('m10_fk15');
            $table->dropIndex('m10_i15');
        });
        Schema::table('refund_payout_intents', function (Blueprint $table): void {
            $table->dropForeign('m10_fk14');
            $table->dropIndex('m10_i14');
        });
        Schema::table('return_financial_resolutions', function (Blueprint $table): void {
            $table->dropForeign('m10_fk13');
            $table->dropIndex('m10_i13');
        });
        Schema::table('return_financial_resolutions', function (Blueprint $table): void {
            $table->dropForeign('m10_fk12');
            $table->dropIndex('m10_i12');
        });
        Schema::table('return_financial_resolutions', function (Blueprint $table): void {
            $table->dropForeign('m10_fk11');
            $table->dropIndex('m10_i11');
        });
        Schema::table('return_financial_resolutions', function (Blueprint $table): void {
            $table->dropForeign('m10_fk10');
            $table->dropIndex('m10_i10');
        });
        Schema::table('return_financial_resolutions', function (Blueprint $table): void {
            $table->dropForeign('m10_fk09');
            $table->dropIndex('m10_i09');
        });
        Schema::table('return_financial_resolutions', function (Blueprint $table): void {
            $table->dropForeign('m10_fk08');
            $table->dropIndex('m10_i08');
        });
        Schema::table('return_financial_resolutions', function (Blueprint $table): void {
            $table->dropForeign('m10_fk07');
            $table->dropIndex('m10_i07');
        });
        Schema::table('return_financial_resolutions', function (Blueprint $table): void {
            $table->dropForeign('m10_fk06');
            $table->dropIndex('m10_i06');
        });
        Schema::table('return_financial_resolutions', function (Blueprint $table): void {
            $table->dropForeign('m10_fk05');
            $table->dropIndex('m10_i05');
        });
        Schema::table('return_financial_resolutions', function (Blueprint $table): void {
            $table->dropForeign('m10_fk04');
            $table->dropIndex('m10_i04');
        });
        Schema::table('return_financial_resolutions', function (Blueprint $table): void {
            $table->dropForeign('m10_fk03');
            $table->dropIndex('m10_i03');
        });
        Schema::table('return_financial_resolutions', function (Blueprint $table): void {
            $table->dropForeign('m10_fk02');
            $table->dropIndex('m10_i02');
        });
        Schema::table('return_financial_resolutions', function (Blueprint $table): void {
            $table->dropForeign('m10_fk01');
            $table->dropIndex('m10_i01');
        });
        DB::statement('ALTER TABLE refund_obligations DROP CHECK robl_values_check');
        $this->replaceLedgerChecks(true);
        Schema::table('refund_payouts', fn (Blueprint $table) => $table->dropUnique('m10_u30'));
        Schema::table('return_financial_resolutions', fn (Blueprint $table) => $table->dropUnique('m10_u29'));
        Schema::table('return_financial_resolutions', fn (Blueprint $table) => $table->dropUnique('m10_u28'));
        Schema::table('return_financial_resolutions', fn (Blueprint $table) => $table->dropUnique('m10_u27'));
        Schema::table('refund_payout_intents', fn (Blueprint $table) => $table->dropUnique('m10_u26'));
        Schema::table('refund_payouts', fn (Blueprint $table) => $table->dropUnique('m10_u25'));
        Schema::table('sale_settlement_snapshots', fn (Blueprint $table) => $table->dropUnique('m10_u24'));
        Schema::table('sale_corrections', fn (Blueprint $table) => $table->dropUnique('m10_u23'));
        Schema::table('sale_returns', fn (Blueprint $table) => $table->dropUnique('m10_u22'));
        Schema::table('cash_events', fn (Blueprint $table) => $table->dropUnique('m10_u21'));
        Schema::table('receivable_entries', fn (Blueprint $table) => $table->dropUnique('m10_u20'));
        Schema::table('refund_obligations', fn (Blueprint $table) => $table->dropUnique('m10_u19'));
        Schema::table('refund_obligations', fn (Blueprint $table) => $table->dropUnique('m10_u18'));
        Schema::table('refund_obligations', fn (Blueprint $table) => $table->dropUnique('m10_u17'));
        Schema::table('refund_payouts', fn (Blueprint $table) => $table->dropUnique('m10_u16'));
        Schema::table('refund_payouts', fn (Blueprint $table) => $table->dropUnique('m10_u15'));
        Schema::table('refund_payouts', fn (Blueprint $table) => $table->dropUnique('m10_u14'));
        Schema::table('refund_payouts', fn (Blueprint $table) => $table->dropUnique('m10_u13'));
        Schema::table('refund_payout_intents', fn (Blueprint $table) => $table->dropUnique('m10_u12'));
        Schema::table('refund_payout_intents', fn (Blueprint $table) => $table->dropUnique('m10_u11'));
        Schema::table('refund_payout_intents', fn (Blueprint $table) => $table->dropUnique('m10_u10'));
        Schema::table('refund_payout_intents', fn (Blueprint $table) => $table->dropUnique('m10_u09'));
        Schema::table('return_financial_resolutions', fn (Blueprint $table) => $table->dropUnique('m10_u08'));
        Schema::table('return_financial_resolutions', fn (Blueprint $table) => $table->dropUnique('m10_u07'));
        Schema::table('return_financial_resolutions', fn (Blueprint $table) => $table->dropUnique('m10_u06'));
        Schema::table('return_financial_resolutions', fn (Blueprint $table) => $table->dropUnique('m10_u05'));
        Schema::table('return_financial_resolutions', fn (Blueprint $table) => $table->dropUnique('m10_u04'));
        Schema::table('return_financial_resolutions', fn (Blueprint $table) => $table->dropUnique('m10_u03'));
        Schema::table('return_financial_resolutions', fn (Blueprint $table) => $table->dropUnique('m10_u02'));
        Schema::table('return_financial_resolutions', fn (Blueprint $table) => $table->dropUnique('m10_u01'));
        Schema::table('receivable_entries', fn (Blueprint $table) => $table->dropColumn(['return_financial_resolution_id']));
        Schema::table('cash_events', fn (Blueprint $table) => $table->dropColumn(['refund_payout_id']));
        Schema::table('refund_obligations', fn (Blueprint $table) => $table->dropColumn(['settlement_correction_id', 'return_financial_resolution_id']));
        DB::statement('ALTER TABLE refund_obligations MODIFY receipt_kind VARCHAR(24) CHARACTER SET ascii COLLATE ascii_bin NOT NULL, MODIFY correction_refund_source_id CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL');
        Schema::table('refund_obligations', fn (Blueprint $table) => $table->foreign(['correction_refund_source_id', 'source_id', 'site_id', 'beneficiary_kind', 'beneficiary_key', 'approved_amount'], 'robl_refund_source_fk')->references(['id', 'correction_id', 'site_id', 'beneficiary_kind', 'beneficiary_key', 'amount'])->on('correction_refund_sources')->restrictOnDelete()->restrictOnUpdate());
        Schema::table('refund_obligations', fn (Blueprint $table) => $table->foreign(['source_id', 'site_id', 'receipt_kind'], 'robl_header_kind_fk')->references(['id', 'site_id', 'receipt_kind'])->on('settlement_corrections')->restrictOnDelete()->restrictOnUpdate());
        Schema::table('refund_obligations', fn (Blueprint $table) => $table->foreign(['source_id', 'sale_id', 'site_id'], 'robl_sale_fk')->references(['id', 'sale_id', 'site_id'])->on('settlement_corrections')->restrictOnDelete()->restrictOnUpdate());
        Schema::table('refund_obligations', fn (Blueprint $table) => $table->foreign(['source_id', 'site_id', 'approved_by', 'request_result_id'], 'robl_approval_fk')->references(['id', 'site_id', 'approved_by', 'approve_request_result_id'])->on('settlement_corrections')->restrictOnDelete()->restrictOnUpdate());
        $this->check('refund_obligations', 'robl_values_check', self::OLD_OBLIGATION);
        foreach (array_reverse(self::TABLES) as $table) {
            Schema::drop($table);
        }
    }

    private function replaceLedgerChecks(bool $old): void
    {
        DB::statement('ALTER TABLE receivable_entries DROP CHECK receivable_entries_values_check, DROP CHECK receivable_entries_source_check');
        $this->check('receivable_entries', 'receivable_entries_values_check', $old ? self::OLD_ENTRY_VALUES : self::NEW_ENTRY_VALUES);
        $this->check('receivable_entries', 'receivable_entries_source_check', $old ? self::OLD_ENTRY_SOURCE : self::NEW_ENTRY_SOURCE);
        DB::statement('ALTER TABLE cash_events DROP CHECK cash_events_values_check');
        $this->check('cash_events', 'cash_events_values_check', $old ? self::OLD_CASH_VALUES : self::NEW_CASH_VALUES);
    }

    private function check(string $table, string $name, string $expression): void
    {
        DB::statement('ALTER TABLE '.$table.' ADD CONSTRAINT '.$name.' CHECK ('.$expression.')');
    }
};
