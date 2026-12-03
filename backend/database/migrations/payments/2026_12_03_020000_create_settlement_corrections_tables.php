<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Database\Schema\ColumnDefinition;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const TABLES = ['settlement_correction_roots', 'settlement_corrections', 'settlement_correction_postings',
        'settlement_correction_segments', 'settlement_correction_account_effects', 'correction_refund_sources', 'refund_obligations'];

    private const MONEY = ['amount_tendered_before', 'amount_tendered_after', 'change_before', 'change_after', 'retained_before', 'retained_after',
        'current_sale_before', 'current_sale_after', 'debt_collection_before', 'debt_collection_after', 'refund_before', 'refund_after',
        'paid_before', 'paid_after', 'credit_before', 'credit_after'];

    private const DELTAS = ['retained_delta', 'current_sale_delta', 'debt_collection_delta', 'refund_delta', 'cash_delta'];

    public function up(): void
    {
        Schema::table('payment_receipts', function (Blueprint $table): void {
            $table->unique(['id', 'site_id', 'shift_id', 'business_period_id', 'cash_session_id', 'kind'], 'receipts_correction_scope_unique');
            $table->unique(['sale_id', 'id', 'site_id'], 'receipts_correction_sale_unique');
        });
        Schema::table('receipt_components', fn (Blueprint $table) => $table->unique(['id', 'receipt_id', 'kind'], 'components_correction_scope_unique'));

        Schema::create('settlement_correction_roots', function (Blueprint $table): void {
            $this->uuid($table, 'id')->primary();
            $this->uuid($table, 'receipt_id')->unique('sroot_receipt_unique');
            $this->uuid($table, 'site_id');
            $table->unsignedInteger('source_version')->default(1);
            $this->uuid($table, 'latest_correction_id')->nullable();
            $this->key($table, 'tip_status', 20)->default('POSTED');
            $this->key($table, 'manifest_fingerprint', 64);
            $table->timestamps(6);
            $table->unique(['id', 'receipt_id', 'site_id'], 'sroot_scope_unique');
            $this->fk($table, ['receipt_id', 'site_id'], 'payment_receipts', ['id', 'site_id'], 'sroot_receipt_fk');
        });
        $this->check('settlement_correction_roots', 'sroot_values_check', "id=receipt_id AND source_version>=1 AND tip_status='POSTED' AND ((source_version=1 AND latest_correction_id IS NULL) OR (source_version>1 AND latest_correction_id IS NOT NULL)) AND manifest_fingerprint REGEXP '^[0-9a-f]{64}$'");

        Schema::create('settlement_corrections', function (Blueprint $table): void {
            $this->uuid($table, 'id')->primary();
            $this->key($table, 'code', 64)->unique('scorr_code_unique');
            foreach (['root_id', 'receipt_id', 'site_id', 'original_shift_id', 'origin_period_id', 'original_cash_session_id', 'expected_shift_id', 'requested_by', 'create_request_result_id'] as $name) {
                $this->uuid($table, $name);
            }
            foreach (['sale_id', 'previous_correction_id', 'posting_shift_id', 'posting_period_id', 'posting_cash_session_id', 'approved_by', 'rejected_by',
                'approve_request_result_id', 'reject_request_result_id', 'cash_effect_session_id'] as $name) {
                $this->uuid($table, $name)->nullable();
            }
            $this->key($table, 'kind', 20);
            $this->key($table, 'receipt_kind', 24);
            $this->key($table, 'status', 20)->default('PENDING_APPROVAL');
            $table->unsignedInteger('source_version');
            $table->unsignedInteger('result_source_version')->nullable();
            $table->unsignedInteger('version')->default(1);
            foreach (['normalized_requested_changes', 'before_manifest', 'evidence_refs'] as $name) {
                $table->json($name);
            }
            foreach (['posting_manifest', 'after_manifest'] as $name) {
                $table->json($name)->nullable();
            }
            $this->key($table, 'before_fingerprint', 64);
            $this->key($table, 'preview_fingerprint', 64)->nullable();
            $table->dateTime('requested_at', 6);
            foreach (['approved_at', 'rejected_at', 'posted_at'] as $name) {
                $table->dateTime($name, 6)->nullable();
            }
            $table->text('request_reason');
            $table->text('rejection_reason')->nullable();
            foreach ([...self::MONEY, ...self::DELTAS, 'sale_total', 'projection_before', 'projection_after'] as $name) {
                $table->decimal($name, 20, 0)->nullable();
            }
            $table->boolean('cash_projection_applied')->default(false);
            $table->unsignedInteger('cash_version_before')->nullable();
            $table->unsignedInteger('cash_version_after')->nullable();
            $table->timestamps(6);
            $table->unique('create_request_result_id', 'scorr_create_claim_unique');
            $table->unique('approve_request_result_id', 'scorr_approve_claim_unique');
            $table->unique('reject_request_result_id', 'scorr_reject_claim_unique');
            $table->unique(['id', 'root_id', 'receipt_id', 'site_id'], 'scorr_scope_unique');
            $table->unique(['id', 'root_id', 'receipt_id', 'site_id', 'result_source_version'], 'scorr_result_scope_unique');
            $table->unique(['id', 'root_id', 'receipt_id', 'site_id', 'posting_shift_id', 'posting_period_id'], 'scorr_posting_scope_unique');
            $table->unique(['id', 'root_id', 'receipt_id', 'site_id', 'source_version', 'result_source_version', 'status'], 'scorr_marker_scope_unique');
            $table->unique(['id', 'sale_id', 'site_id'], 'scorr_sale_scope_unique');
            $table->unique(['id', 'site_id', 'receipt_kind'], 'scorr_kind_scope_unique');
            $table->unique(['id', 'site_id', 'approved_by', 'approve_request_result_id'], 'scorr_approval_scope_unique');
            $this->fk($table, ['root_id', 'receipt_id', 'site_id'], 'settlement_correction_roots', ['id', 'receipt_id', 'site_id'], 'scorr_root_fk');
            $this->fk($table, ['receipt_id', 'site_id', 'original_shift_id', 'origin_period_id', 'original_cash_session_id', 'receipt_kind'],
                'payment_receipts', ['id', 'site_id', 'shift_id', 'business_period_id', 'cash_session_id', 'kind'], 'scorr_receipt_scope_fk');
            $this->fk($table, ['sale_id', 'receipt_id', 'site_id'], 'payment_receipts', ['sale_id', 'id', 'site_id'], 'scorr_sale_fk');
            $this->fk($table, ['site_id', 'expected_shift_id'], 'shifts', ['site_id', 'id'], 'scorr_expected_shift_fk');
            $this->fk($table, ['posting_cash_session_id', 'site_id', 'posting_shift_id', 'posting_period_id'],
                'cash_sessions', ['id', 'site_id', 'shift_id', 'business_period_id'], 'scorr_posting_session_fk');
            $this->fk($table, ['cash_effect_session_id', 'site_id', 'posting_shift_id', 'posting_period_id'],
                'cash_sessions', ['id', 'site_id', 'shift_id', 'business_period_id'], 'scorr_effect_session_fk');
            foreach (['requested_by', 'approved_by', 'rejected_by'] as $name) {
                $this->fk($table, [$name], 'users', ['id'], 'scorr_'.$name.'_fk');
            }
            foreach (['create_request_result_id', 'approve_request_result_id', 'reject_request_result_id'] as $index => $name) {
                $this->fk($table, [$name], 'request_results', ['id'], 'scorr_claim_'.$index.'_fk');
            }
        });
        $this->correctionChecks();

        Schema::create('settlement_correction_postings', function (Blueprint $table): void {
            $this->uuid($table, 'id')->primary();
            foreach (['correction_id', 'root_id', 'receipt_id', 'site_id'] as $name) {
                $this->uuid($table, $name);
            }
            $table->unsignedInteger('source_version');
            $table->unsignedInteger('result_source_version');
            $this->key($table, 'correction_status', 20)->default('POSTED');
            $table->dateTime('posted_at', 6);
            $table->timestamps(6);
            $table->unique('correction_id', 'spost_correction_unique');
            $table->unique(['root_id', 'source_version'], 'spost_successor_unique');
            $table->unique(['correction_id', 'root_id', 'result_source_version', 'correction_status'], 'spost_tip_unique');
            $this->fk($table, ['correction_id', 'root_id', 'receipt_id', 'site_id', 'source_version', 'result_source_version', 'correction_status'],
                'settlement_corrections', ['id', 'root_id', 'receipt_id', 'site_id', 'source_version', 'result_source_version', 'status'], 'spost_header_fk');
        });
        $this->check('settlement_correction_postings', 'spost_values_check', "source_version>=1 AND source_version<4294967295 AND result_source_version=source_version+1 AND correction_status='POSTED'");
        Schema::table('settlement_correction_roots', fn (Blueprint $table) => $this->fk($table,
            ['latest_correction_id', 'id', 'source_version', 'tip_status'], 'settlement_correction_postings',
            ['correction_id', 'root_id', 'result_source_version', 'correction_status'], 'sroot_tip_fk'));
        Schema::table('settlement_corrections', fn (Blueprint $table) => $this->fk($table,
            ['previous_correction_id', 'root_id', 'source_version', 'previous_status'], 'settlement_correction_postings',
            ['correction_id', 'root_id', 'result_source_version', 'correction_status'], 'scorr_previous_fk'));

        Schema::create('settlement_correction_segments', function (Blueprint $table): void {
            $this->uuid($table, 'id')->primary();
            foreach (['root_id', 'receipt_id', 'site_id', 'origin_segment_id'] as $name) {
                $this->uuid($table, $name);
            }
            foreach (['correction_id', 'parent_segment_id', 'receipt_component_id', 'customer_id', 'account_id', 'correction_refund_source_id'] as $name) {
                $this->uuid($table, $name)->nullable();
            }
            $table->unsignedInteger('revision');
            $table->unsignedInteger('line_no');
            $table->unsignedInteger('parent_revision')->nullable();
            $table->unsignedInteger('origin_revision')->default(1);
            $this->key($table, 'kind', 24);
            $this->key($table, 'status', 20)->default('POSTING');
            $table->decimal('amount', 20, 0);
            $this->beneficiary($table);
            $table->timestamps(6);
            $table->unique(['root_id', 'revision', 'line_no'], 'sseg_revision_line_unique');
            $table->unique(['id', 'root_id', 'receipt_id', 'site_id', 'revision'], 'sseg_origin_unique');
            $table->unique(['id', 'root_id', 'receipt_id', 'site_id', 'revision', 'origin_segment_id'], 'sseg_parent_unique');
            $table->unique(['id', 'correction_id', 'root_id', 'receipt_id', 'site_id', 'beneficiary_kind', 'beneficiary_key', 'amount', 'kind'], 'sseg_refund_scope_unique');
            $this->fk($table, ['root_id', 'receipt_id', 'site_id'], 'settlement_correction_roots', ['id', 'receipt_id', 'site_id'], 'sseg_root_fk');
            $this->fk($table, ['correction_id', 'root_id', 'receipt_id', 'site_id', 'revision'],
                'settlement_corrections', ['id', 'root_id', 'receipt_id', 'site_id', 'result_source_version'], 'sseg_header_fk');
            $this->fk($table, ['receipt_component_id', 'receipt_id', 'kind'], 'receipt_components', ['id', 'receipt_id', 'kind'], 'sseg_component_fk');
            $this->fk($table, ['origin_segment_id', 'root_id', 'receipt_id', 'site_id', 'origin_revision'],
                'settlement_correction_segments', ['id', 'root_id', 'receipt_id', 'site_id', 'revision'], 'sseg_origin_fk');
            $this->fk($table, ['parent_segment_id', 'root_id', 'receipt_id', 'site_id', 'parent_revision', 'origin_segment_id'],
                'settlement_correction_segments', ['id', 'root_id', 'receipt_id', 'site_id', 'revision', 'origin_segment_id'], 'sseg_parent_fk');
            $this->fk($table, ['account_id', 'customer_id', 'site_id'], 'customer_site_accounts', ['id', 'customer_id', 'site_id'], 'sseg_account_fk');
            $this->fk($table, ['customer_id'], 'customers', ['id'], 'sseg_customer_fk');
        });
        $this->check('settlement_correction_segments', 'sseg_values_check', "amount>0 AND revision>=1 AND line_no>=1 AND origin_revision=1 AND status IN ('POSTING','POSTED') AND ((revision=1 AND correction_id IS NULL AND receipt_component_id IS NOT NULL AND id=receipt_component_id AND parent_segment_id IS NULL AND parent_revision IS NULL AND origin_segment_id=id AND kind IN ('CURRENT_SALE','DEBT_COLLECTION') AND status='POSTED') OR (revision>1 AND correction_id IS NOT NULL AND receipt_component_id IS NULL AND parent_segment_id IS NOT NULL AND parent_revision IS NOT NULL AND parent_revision>=1 AND parent_revision<revision AND parent_segment_id<>id))");
        $this->check('settlement_correction_segments', 'sseg_kind_check', "((kind='DEBT_COLLECTION' AND customer_id IS NOT NULL AND account_id IS NOT NULL AND beneficiary_kind='CUSTOMER' AND correction_refund_source_id IS NULL) OR (kind='CURRENT_SALE' AND account_id IS NULL AND correction_refund_source_id IS NULL) OR (kind='REFUND_PAYABLE' AND revision>1 AND account_id IS NULL AND beneficiary_kind IN ('CUSTOMER','REFERENCE') AND (status='POSTING' OR correction_refund_source_id IS NOT NULL)))");
        $this->check('settlement_correction_segments', 'sseg_beneficiary_check', $this->beneficiaryCheck(true));

        Schema::create('settlement_correction_account_effects', function (Blueprint $table): void {
            $this->uuid($table, 'id')->primary();
            foreach (['correction_id', 'root_id', 'receipt_id', 'account_id', 'customer_id', 'site_id', 'posting_shift_id', 'posting_period_id'] as $name) {
                $this->uuid($table, $name);
            }
            $this->uuid($table, 'entry_id')->nullable()->unique('sceff_entry_unique');
            $table->unsignedInteger('line_no');
            $this->key($table, 'kind', 24);
            foreach (['signed_amount', 'balance_before', 'balance_after'] as $name) {
                $table->decimal($name, 20, 0);
            }
            $table->unsignedInteger('version_before');
            $table->unsignedInteger('version_after');
            $table->unsignedBigInteger('sequence_before');
            $table->unsignedBigInteger('sequence_after');
            $table->timestamps(6);
            $table->unique(['correction_id', 'account_id'], 'sceff_account_unique');
            $table->unique(['correction_id', 'line_no'], 'sceff_line_unique');
            $table->unique(['id', 'correction_id', 'line_no', 'account_id', 'customer_id', 'site_id', 'posting_shift_id', 'posting_period_id'], 'sceff_entry_scope_unique');
            $this->fk($table, ['correction_id', 'root_id', 'receipt_id', 'site_id', 'posting_shift_id', 'posting_period_id'],
                'settlement_corrections', ['id', 'root_id', 'receipt_id', 'site_id', 'posting_shift_id', 'posting_period_id'], 'sceff_header_fk');
            $this->fk($table, ['account_id', 'customer_id', 'site_id'], 'customer_site_accounts', ['id', 'customer_id', 'site_id'], 'sceff_account_fk');
        });
        $this->check('settlement_correction_account_effects', 'sceff_values_check', "line_no>=1 AND signed_amount<>0 AND balance_before>=0 AND balance_after>=0 AND balance_after=balance_before+signed_amount AND version_before>=1 AND version_before<4294967295 AND version_after=version_before+1 AND sequence_before<18446744073709551615 AND sequence_after>sequence_before AND sequence_after-sequence_before=1 AND ((kind='CUSTOMER_RESTORE' AND signed_amount>0) OR (kind='CUSTOMER_APPLY' AND signed_amount<0) OR kind='AMOUNT_NET')");

        Schema::create('correction_refund_sources', function (Blueprint $table): void {
            $this->uuid($table, 'id')->primary();
            foreach (['correction_id', 'root_id', 'receipt_id', 'site_id', 'segment_id'] as $name) {
                $this->uuid($table, $name);
            }
            $this->uuid($table, 'customer_id')->nullable();
            $this->key($table, 'segment_kind', 24)->default('REFUND_PAYABLE');
            $this->beneficiary($table);
            $table->decimal('amount', 20, 0);
            $table->timestamps(6);
            $table->unique('correction_id', 'crfs_correction_unique');
            $table->unique('segment_id', 'crfs_segment_unique');
            $table->unique(['id', 'root_id', 'receipt_id', 'site_id', 'beneficiary_kind', 'beneficiary_key', 'amount'], 'crfs_segment_scope_unique');
            $table->unique(['id', 'correction_id', 'site_id', 'beneficiary_kind', 'beneficiary_key', 'amount'], 'crfs_obligation_scope_unique');
            $this->fk($table, ['correction_id', 'root_id', 'receipt_id', 'site_id'], 'settlement_corrections', ['id', 'root_id', 'receipt_id', 'site_id'], 'crfs_header_fk');
            $this->fk($table, ['segment_id', 'correction_id', 'root_id', 'receipt_id', 'site_id', 'beneficiary_kind', 'beneficiary_key', 'amount', 'segment_kind'],
                'settlement_correction_segments', ['id', 'correction_id', 'root_id', 'receipt_id', 'site_id', 'beneficiary_kind', 'beneficiary_key', 'amount', 'kind'], 'crfs_segment_fk');
            $this->fk($table, ['customer_id'], 'customers', ['id'], 'crfs_customer_fk');
        });
        $this->check('correction_refund_sources', 'crfs_values_check', "amount>0 AND segment_kind='REFUND_PAYABLE' AND ".$this->beneficiaryCheck(false));
        Schema::table('settlement_correction_segments', fn (Blueprint $table) => $this->fk($table,
            ['correction_refund_source_id', 'root_id', 'receipt_id', 'site_id', 'beneficiary_kind', 'beneficiary_key', 'amount'],
            'correction_refund_sources', ['id', 'root_id', 'receipt_id', 'site_id', 'beneficiary_kind', 'beneficiary_key', 'amount'], 'sseg_refund_backref_fk'));

        Schema::create('refund_obligations', function (Blueprint $table): void {
            $this->uuid($table, 'id')->primary();
            $this->key($table, 'source_type', 24)->default('CORRECTION');
            $this->key($table, 'receipt_kind', 24);
            foreach (['source_id', 'correction_refund_source_id', 'site_id', 'approved_by', 'request_result_id'] as $name) {
                $this->uuid($table, $name);
            }
            foreach (['sale_id', 'customer_id'] as $name) {
                $this->uuid($table, $name)->nullable();
            }
            $this->beneficiary($table);
            foreach (['approved_amount', 'paid_amount', 'remaining_amount', 'reserved_amount'] as $name) {
                $column = $table->decimal($name, 20, 0);
                if (in_array($name, ['paid_amount', 'reserved_amount'], true)) {
                    $column->default(0);
                }
            }
            $table->unsignedInteger('version')->default(1);
            $this->key($table, 'status', 32)->default('APPROVED_PENDING_PAYOUT');
            $table->dateTime('approved_at', 6);
            $table->timestamps(6);
            $table->unique(['source_type', 'source_id'], 'robl_source_unique');
            $table->unique('correction_refund_source_id', 'robl_refund_source_unique');
            $this->fk($table, ['correction_refund_source_id', 'source_id', 'site_id', 'beneficiary_kind', 'beneficiary_key', 'approved_amount'],
                'correction_refund_sources', ['id', 'correction_id', 'site_id', 'beneficiary_kind', 'beneficiary_key', 'amount'], 'robl_refund_source_fk');
            $this->fk($table, ['source_id', 'site_id', 'receipt_kind'], 'settlement_corrections', ['id', 'site_id', 'receipt_kind'], 'robl_header_kind_fk');
            $this->fk($table, ['source_id', 'sale_id', 'site_id'], 'settlement_corrections', ['id', 'sale_id', 'site_id'], 'robl_sale_fk');
            $this->fk($table, ['source_id', 'site_id', 'approved_by', 'request_result_id'],
                'settlement_corrections', ['id', 'site_id', 'approved_by', 'approve_request_result_id'], 'robl_approval_fk');
            $this->fk($table, ['customer_id'], 'customers', ['id'], 'robl_customer_fk');
        });
        $this->check('refund_obligations', 'robl_values_check', "source_type='CORRECTION' AND approved_amount>0 AND paid_amount=0 AND reserved_amount=0 AND remaining_amount=approved_amount AND approved_amount=paid_amount+remaining_amount AND reserved_amount>=0 AND reserved_amount<=remaining_amount AND version=1 AND status='APPROVED_PENDING_PAYOUT' AND ((receipt_kind='CHECKOUT' AND sale_id IS NOT NULL) OR (receipt_kind='DEBT_COLLECTION' AND sale_id IS NULL)) AND ".$this->beneficiaryCheck(false));

        Schema::table('receivable_entries', function (Blueprint $table): void {
            $this->uuid($table, 'settlement_correction_id')->nullable();
            $this->uuid($table, 'settlement_correction_effect_id')->nullable()->unique('entries_correction_effect_unique');
            $table->unsignedInteger('correction_effect_no')->nullable();
            $table->unique(['id', 'settlement_correction_effect_id', 'settlement_correction_id', 'correction_effect_no', 'account_id', 'customer_id', 'site_id', 'shift_id', 'business_period_id'], 'entries_correction_backref_unique');
            $table->index(['settlement_correction_effect_id', 'settlement_correction_id', 'correction_effect_no', 'account_id', 'customer_id', 'site_id', 'shift_id', 'business_period_id'], 'entries_correction_effect_index');
            $this->fk($table, ['settlement_correction_effect_id', 'settlement_correction_id', 'correction_effect_no', 'account_id', 'customer_id', 'site_id', 'shift_id', 'business_period_id'],
                'settlement_correction_account_effects', ['id', 'correction_id', 'line_no', 'account_id', 'customer_id', 'site_id', 'posting_shift_id', 'posting_period_id'], 'entries_correction_effect_fk');
        });
        Schema::table('settlement_correction_account_effects', fn (Blueprint $table) => $this->fk($table,
            ['entry_id', 'id', 'correction_id', 'line_no', 'account_id', 'customer_id', 'site_id', 'posting_shift_id', 'posting_period_id'], 'receivable_entries',
            ['id', 'settlement_correction_effect_id', 'settlement_correction_id', 'correction_effect_no', 'account_id', 'customer_id', 'site_id', 'shift_id', 'business_period_id'], 'sceff_entry_backref_fk'));
        $this->entryChecks(false);
    }

    public function down(): void
    {
        // Guard all history, anchors, pending and rejected requests BEFORE the first DDL.
        foreach (self::TABLES as $table) {
            if (DB::table($table)->exists()) {
                throw new RuntimeException('Refuse B15 downgrade with correction/root/obligation history; restore the reviewed backup.');
            }
        }
        if (DB::table('receivable_entries')->where('source_type', 'SETTLEMENT_CORRECTION')->orWhereNotNull('settlement_correction_id')
            ->orWhereNotNull('settlement_correction_effect_id')->orWhereNotNull('correction_effect_no')->exists()) {
            throw new RuntimeException('Refuse B15 downgrade with typed correction ledger history.');
        }
        Schema::table('settlement_correction_account_effects', fn (Blueprint $table) => $table->dropForeign('sceff_entry_backref_fk'));
        Schema::table('settlement_correction_segments', fn (Blueprint $table) => $table->dropForeign('sseg_refund_backref_fk'));
        Schema::table('settlement_correction_roots', fn (Blueprint $table) => $table->dropForeign('sroot_tip_fk'));
        Schema::table('settlement_corrections', fn (Blueprint $table) => $table->dropForeign('scorr_previous_fk'));
        Schema::table('receivable_entries', function (Blueprint $table): void {
            $table->dropForeign('entries_correction_effect_fk');
            $table->dropIndex('entries_correction_effect_index');
            $table->dropUnique('entries_correction_effect_unique');
            $table->dropUnique('entries_correction_backref_unique');
        });
        $this->entryChecks(true);
        Schema::table('receivable_entries', fn (Blueprint $table) => $table->dropColumn(['settlement_correction_id', 'settlement_correction_effect_id', 'correction_effect_no']));
        foreach (array_reverse(self::TABLES) as $table) {
            Schema::drop($table);
        }
        Schema::table('receipt_components', fn (Blueprint $table) => $table->dropUnique('components_correction_scope_unique'));
        Schema::table('payment_receipts', function (Blueprint $table): void {
            $table->dropUnique('receipts_correction_scope_unique');
            $table->dropUnique('receipts_correction_sale_unique');
        });
    }

    private function correctionChecks(): void
    {
        // previous_status is a regular discriminator: FK never targets a generated expression.
        Schema::table('settlement_corrections', fn (Blueprint $table) => $this->key($table, 'previous_status', 20)->default('POSTED'));
        $this->check('settlement_corrections', 'scorr_identity_check', "CHAR_LENGTH(TRIM(code))>0 AND CHAR_LENGTH(TRIM(request_reason))>0 AND kind IN ('AMOUNT','CUSTOMER') AND receipt_kind IN ('CHECKOUT','DEBT_COLLECTION') AND (kind<>'CUSTOMER' OR receipt_kind='DEBT_COLLECTION') AND ((receipt_kind='CHECKOUT' AND sale_id IS NOT NULL) OR (receipt_kind='DEBT_COLLECTION' AND sale_id IS NULL)) AND source_version>=1 AND version>=1 AND previous_status='POSTED' AND ((source_version=1 AND previous_correction_id IS NULL) OR (source_version>1 AND previous_correction_id IS NOT NULL)) AND before_fingerprint REGEXP '^[0-9a-f]{64}$' AND JSON_TYPE(normalized_requested_changes)='OBJECT' AND JSON_TYPE(before_manifest)='OBJECT' AND JSON_TYPE(evidence_refs)='ARRAY'");
        $moneyPresent = implode(' AND ', array_map(fn (string $name): string => $name.' IS NOT NULL AND '.$name.'>=0', self::MONEY));
        $deltaPresent = implode(' AND ', array_map(fn (string $name): string => $name.' IS NOT NULL', self::DELTAS));
        $moneyAbsent = implode(' AND ', array_map(fn (string $name): string => $name.' IS NULL', [...self::MONEY, ...self::DELTAS, 'sale_total']));
        $noCash = 'cash_projection_applied=0 AND cash_effect_session_id IS NULL AND cash_version_before IS NULL AND cash_version_after IS NULL AND projection_before IS NULL AND projection_after IS NULL';
        $noApproval = 'approved_by IS NULL AND approved_at IS NULL AND approve_request_result_id IS NULL AND result_source_version IS NULL AND posting_shift_id IS NULL AND posting_period_id IS NULL AND posting_cash_session_id IS NULL AND posting_manifest IS NULL AND after_manifest IS NULL AND preview_fingerprint IS NULL AND posted_at IS NULL AND '.$moneyAbsent.' AND '.$noCash;
        $noRejection = 'rejected_by IS NULL AND rejected_at IS NULL AND reject_request_result_id IS NULL AND rejection_reason IS NULL';
        $posting = "approved_by IS NOT NULL AND approved_at IS NOT NULL AND approve_request_result_id IS NOT NULL AND source_version<4294967295 AND result_source_version IS NOT NULL AND result_source_version=source_version+1 AND posting_shift_id IS NOT NULL AND posting_period_id IS NOT NULL AND posting_cash_session_id IS NOT NULL AND posting_manifest IS NOT NULL AND after_manifest IS NOT NULL AND JSON_TYPE(posting_manifest)='OBJECT' AND JSON_TYPE(after_manifest)='OBJECT' AND preview_fingerprint IS NOT NULL AND preview_fingerprint REGEXP '^[0-9a-f]{64}$' AND ".$moneyPresent.' AND '.$deltaPresent.' AND '.$noRejection;
        $this->check('settlement_corrections', 'scorr_phase_check', "((status='PENDING_APPROVAL' AND ".$noApproval.' AND '.$noRejection.") OR (status='REJECTED' AND ".$noApproval." AND rejected_by IS NOT NULL AND rejected_at IS NOT NULL AND reject_request_result_id IS NOT NULL AND rejection_reason IS NOT NULL AND CHAR_LENGTH(TRIM(rejection_reason))>0) OR (status='POSTING' AND ".$posting." AND posted_at IS NULL) OR (status='POSTED' AND ".$posting.' AND posted_at IS NOT NULL))');
        $this->check('settlement_corrections', 'scorr_money_check', "status NOT IN ('POSTING','POSTED') OR (amount_tendered_before=change_before+retained_before AND amount_tendered_after=change_after+retained_after AND retained_before=current_sale_before+debt_collection_before+refund_before AND retained_after=current_sale_after+debt_collection_after+refund_after AND retained_delta=retained_after-retained_before AND current_sale_delta=current_sale_after-current_sale_before AND debt_collection_delta=debt_collection_after-debt_collection_before AND refund_delta=refund_after-refund_before AND retained_delta=current_sale_delta+debt_collection_delta+refund_delta AND cash_delta=retained_delta AND paid_before=current_sale_before AND paid_after=current_sale_after AND ((receipt_kind='CHECKOUT' AND sale_total IS NOT NULL AND sale_total>=0 AND sale_total=paid_before+credit_before AND sale_total=paid_after+credit_after) OR (receipt_kind='DEBT_COLLECTION' AND sale_total IS NULL AND current_sale_before=0 AND current_sale_after=0 AND credit_before=0 AND credit_after=0)) AND (kind<>'CUSTOMER' OR (retained_delta=0 AND amount_tendered_before=amount_tendered_after AND change_before=change_after)))");
        $this->check('settlement_corrections', 'scorr_cash_check', "status NOT IN ('POSTING','POSTED') OR ((".$noCash.') OR (cash_projection_applied=1 AND cash_delta<>0 AND cash_effect_session_id IS NOT NULL AND cash_effect_session_id=original_cash_session_id AND cash_effect_session_id=posting_cash_session_id AND original_shift_id=posting_shift_id AND origin_period_id=posting_period_id AND cash_version_before IS NOT NULL AND cash_version_before>=1 AND cash_version_before<4294967295 AND cash_version_after IS NOT NULL AND cash_version_after=cash_version_before+1 AND projection_before IS NOT NULL AND projection_before>=0 AND projection_after IS NOT NULL AND projection_after>=0 AND projection_after=projection_before+cash_delta))');
    }

    private function entryChecks(bool $m09): void
    {
        $values = "sequence>=1 AND balance_before>=0 AND balance_after>=0 AND balance_after=balance_before+signed_amount AND ((entry_type='OPENING' AND signed_amount>=0 AND shift_id IS NULL AND business_period_id IS NULL) OR (entry_type='ADJUSTMENT' AND signed_amount<>0 AND shift_id IS NOT NULL AND business_period_id IS NOT NULL) OR (entry_type='SALE_CREDIT' AND signed_amount>0 AND shift_id IS NOT NULL AND business_period_id IS NOT NULL) OR (entry_type='DEBT_COLLECTION' AND signed_amount<0 AND shift_id IS NOT NULL AND business_period_id IS NOT NULL)".($m09 ? '' : " OR (entry_type='CORRECTION' AND signed_amount<>0 AND shift_id IS NOT NULL AND business_period_id IS NOT NULL)").')';
        $source = "((source_type='OPENING_RECEIVABLE' AND source_leg='OPENING' AND entry_type='OPENING' AND opening_receivable_id IS NOT NULL AND opening_receivable_id=source_id AND receivable_adjustment_id IS NULL AND sale_settlement_snapshot_id IS NULL AND payment_receipt_id IS NULL) OR (source_type='RECEIVABLE_ADJUSTMENT' AND source_leg='ADJUSTMENT' AND entry_type='ADJUSTMENT' AND receivable_adjustment_id IS NOT NULL AND receivable_adjustment_id=source_id AND opening_receivable_id IS NULL AND sale_settlement_snapshot_id IS NULL AND payment_receipt_id IS NULL) OR (source_type='SALE_SETTLEMENT_SNAPSHOT' AND source_leg='SALE_CREDIT' AND entry_type='SALE_CREDIT' AND sale_settlement_snapshot_id IS NOT NULL AND sale_settlement_snapshot_id=source_id AND opening_receivable_id IS NULL AND receivable_adjustment_id IS NULL AND payment_receipt_id IS NULL AND reversal_of_id IS NULL) OR (source_type='PAYMENT_RECEIPT' AND source_leg='DEBT_COLLECTION' AND entry_type='DEBT_COLLECTION' AND payment_receipt_id IS NOT NULL AND payment_receipt_id=source_id AND opening_receivable_id IS NULL AND receivable_adjustment_id IS NULL AND sale_settlement_snapshot_id IS NULL AND reversal_of_id IS NULL))";
        if (! $m09) {
            $source = '(('.$source." AND settlement_correction_id IS NULL AND settlement_correction_effect_id IS NULL AND correction_effect_no IS NULL) OR (source_type='SETTLEMENT_CORRECTION' AND entry_type='CORRECTION' AND settlement_correction_id IS NOT NULL AND settlement_correction_effect_id IS NOT NULL AND correction_effect_no IS NOT NULL AND correction_effect_no>=1 AND source_id=settlement_correction_id AND source_leg=CONCAT('ACCOUNT_EFFECT:',correction_effect_no) AND signed_amount<>0 AND opening_receivable_id IS NULL AND receivable_adjustment_id IS NULL AND sale_settlement_snapshot_id IS NULL AND payment_receipt_id IS NULL AND reversal_of_id IS NULL))";
        }
        DB::statement('ALTER TABLE receivable_entries DROP CHECK receivable_entries_values_check, DROP CHECK receivable_entries_source_check, ADD CONSTRAINT receivable_entries_values_check CHECK ('.$values.'), ADD CONSTRAINT receivable_entries_source_check CHECK ('.$source.')');
    }

    private function beneficiary(Blueprint $table): void
    {
        $this->key($table, 'beneficiary_kind', 16);
        $table->string('beneficiary_key', 191)->charset('utf8mb4')->collation('utf8mb4_bin');
        $table->string('recipient_reference', 191)->charset('utf8mb4')->collation('utf8mb4_bin')->nullable();
    }

    private function beneficiaryCheck(bool $anonymous): string
    {
        return "((beneficiary_kind='CUSTOMER' AND customer_id IS NOT NULL AND recipient_reference IS NULL AND beneficiary_key=customer_id) OR (beneficiary_kind='REFERENCE' AND customer_id IS NULL AND recipient_reference IS NOT NULL AND CHAR_LENGTH(TRIM(recipient_reference))>0 AND beneficiary_key=recipient_reference)".($anonymous ? " OR (beneficiary_kind='ANONYMOUS' AND kind='CURRENT_SALE' AND customer_id IS NULL AND recipient_reference IS NULL AND beneficiary_key='ANONYMOUS')" : '').')';
    }

    private function uuid(Blueprint $table, string $name): ColumnDefinition
    {
        return $table->char($name, 36)->charset('ascii')->collation('ascii_bin');
    }

    private function key(Blueprint $table, string $name, int $length): ColumnDefinition
    {
        return $table->string($name, $length)->charset('ascii')->collation('ascii_bin');
    }

    /** @param list<string> $columns
     * @param  list<string>  $references
     */
    /** @param list<string> $columns
     * @param  list<string>  $references
     */
    private function fk(Blueprint $table, array $columns, string $parent, array $references, string $name): void
    {
        $table->foreign($columns, $name)->references($references)->on($parent)->restrictOnDelete()->restrictOnUpdate();
    }

    private function check(string $table, string $name, string $expression): void
    {
        DB::statement('ALTER TABLE '.$table.' ADD CONSTRAINT '.$name.' CHECK ('.$expression.')');
    }
};
