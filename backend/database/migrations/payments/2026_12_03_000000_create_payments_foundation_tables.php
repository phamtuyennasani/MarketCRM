<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Database\Schema\ColumnDefinition;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const TABLES = ['receivable_cutover_batches', 'site_payment_settings', 'customer_financial_provenance', 'customer_site_accounts', 'opening_receivables', 'receivable_adjustments', 'receivable_entries', 'cash_sources', 'cash_sessions', 'cash_source_uses', 'cash_events'];

    public function up(): void
    {
        Schema::table('shifts', fn (Blueprint $table) => $table->unique(['site_id', 'id', 'business_period_id', 'operating_mode'], 'shifts_cash_mode_scope_unique'));
        Schema::table('shift_close_snapshots', fn (Blueprint $table) => $table->unique(['id', 'site_id', 'shift_id', 'business_period_id'], 'close_snapshots_financial_scope_unique'));

        Schema::create('receivable_cutover_batches', function (Blueprint $table): void {
            $this->uuid($table, 'id')->primary();
            $this->reference($table, 'site_id', 'sites');
            $this->textKey($table, 'code', 64);
            $this->textKey($table, 'state', 24)->default('PREPARING');
            $table->unsignedInteger('version')->default(1);
            foreach (['proposed_cutoff_at', 'final_cutoff_at', 'frozen_at', 'activated_at', 'cancelled_at'] as $name) {
                $table->dateTime($name, 6)->nullable();
            }
            foreach (['legacy_shift_id', 'legacy_business_period_id', 'legacy_close_snapshot_id', 'activation_epoch_id'] as $name) {
                $this->uuid($table, $name)->nullable();
            }
            $this->textKey($table, 'legacy_basis_fingerprint', 64)->nullable();
            $table->text('source_note');
            $this->reference($table, 'created_by', 'users');
            foreach (['frozen_by', 'activated_by', 'cancelled_by'] as $name) {
                $this->reference($table, $name, 'users', true);
            }
            $this->reference($table, 'effective_business_period_id', 'business_periods', true);
            $table->text('cancellation_reason')->nullable();
            $table->unique(['site_id', 'code'], 'cutover_site_code_unique');
            $table->unique(['id', 'site_id'], 'cutover_site_scope_unique');
            $table->unique(['id', 'site_id', 'activation_epoch_id'], 'cutover_epoch_scope_unique');
            $this->foreign($table, ['site_id', 'legacy_shift_id', 'legacy_business_period_id'], 'shifts', ['site_id', 'id', 'business_period_id'], 'cutover_legacy_shift_fk');
            $this->foreign($table, ['legacy_close_snapshot_id', 'site_id', 'legacy_shift_id', 'legacy_business_period_id'], 'shift_close_snapshots', ['id', 'site_id', 'shift_id', 'business_period_id'], 'cutover_legacy_snapshot_fk');
            $table->timestamps(6);
        });
        $this->check('receivable_cutover_batches', 'cutover_values_check', "version>=1 AND CHAR_LENGTH(TRIM(code))>0 AND CHAR_LENGTH(TRIM(source_note))>0 AND state IN ('PREPARING','LEGACY_FROZEN','ACTIVE','CANCELLED')");
        $this->check('receivable_cutover_batches', 'cutover_freeze_check', "((state IN ('PREPARING','CANCELLED') AND final_cutoff_at IS NULL AND legacy_shift_id IS NULL AND legacy_business_period_id IS NULL AND legacy_close_snapshot_id IS NULL AND legacy_basis_fingerprint IS NULL AND frozen_by IS NULL AND frozen_at IS NULL) OR (state IN ('LEGACY_FROZEN','ACTIVE') AND final_cutoff_at IS NOT NULL AND legacy_shift_id IS NOT NULL AND legacy_business_period_id IS NOT NULL AND legacy_close_snapshot_id IS NOT NULL AND legacy_basis_fingerprint IS NOT NULL AND legacy_basis_fingerprint REGEXP '^[0-9a-f]{64}$' AND frozen_by IS NOT NULL AND frozen_at IS NOT NULL))");
        $this->check('receivable_cutover_batches', 'cutover_activation_check', "((state='ACTIVE' AND activation_epoch_id IS NOT NULL AND activated_by IS NOT NULL AND activated_at IS NOT NULL AND effective_business_period_id IS NOT NULL) OR (state<>'ACTIVE' AND activation_epoch_id IS NULL AND activated_by IS NULL AND activated_at IS NULL AND effective_business_period_id IS NULL))");
        $this->check('receivable_cutover_batches', 'cutover_cancel_check', "((state='CANCELLED' AND cancelled_by IS NOT NULL AND cancelled_at IS NOT NULL AND cancellation_reason IS NOT NULL AND CHAR_LENGTH(TRIM(cancellation_reason))>0) OR (state<>'CANCELLED' AND cancelled_by IS NULL AND cancelled_at IS NULL AND cancellation_reason IS NULL))");

        Schema::create('site_payment_settings', function (Blueprint $table): void {
            $this->reference($table, 'site_id', 'sites')->primary();
            $table->boolean('enabled')->default(false);
            $this->uuid($table, 'cutover_batch_id')->nullable();
            $this->uuid($table, 'activation_epoch_id')->nullable();
            $table->unsignedInteger('version')->default(1);
            $this->reference($table, 'activated_by', 'users', true);
            $table->dateTime('activated_at', 6)->nullable();
            $this->foreign($table, ['cutover_batch_id', 'site_id'], 'receivable_cutover_batches', ['id', 'site_id'], 'payment_settings_batch_fk');
            $this->foreign($table, ['cutover_batch_id', 'site_id', 'activation_epoch_id'], 'receivable_cutover_batches', ['id', 'site_id', 'activation_epoch_id'], 'payment_settings_epoch_fk');
            $table->timestamps(6);
        });
        $this->check('site_payment_settings', 'payment_settings_state_check', 'version>=1 AND enabled IN (0,1) AND ((enabled=1 AND cutover_batch_id IS NOT NULL AND activation_epoch_id IS NOT NULL AND activated_by IS NOT NULL AND activated_at IS NOT NULL) OR (enabled=0 AND activation_epoch_id IS NULL AND activated_by IS NULL AND activated_at IS NULL))');

        Schema::create('customer_financial_provenance', function (Blueprint $table): void {
            $this->uuid($table, 'id')->primary();
            $this->reference($table, 'customer_id', 'customers');
            $this->reference($table, 'site_id', 'sites');
            $this->textKey($table, 'origin', 32);
            $this->textKey($table, 'observed_financial_state', 24);
            $this->uuid($table, 'cutover_batch_id')->nullable();
            $this->uuid($table, 'activation_epoch_id')->nullable();
            $this->reference($table, 'creation_command_id', 'request_results', true);
            $this->reference($table, 'created_by', 'users');
            $table->dateTime('observed_at', 6);
            $this->textKey($table, 'legacy_history_fingerprint', 64);
            $table->text('source_note');
            $table->unique(['customer_id', 'site_id'], 'financial_provenance_customer_site_unique');
            $table->unique(['id', 'customer_id', 'site_id'], 'financial_provenance_scope_unique');
            $table->unique(['id', 'customer_id', 'site_id', 'cutover_batch_id'], 'financial_provenance_batch_unique');
            $table->unique(['id', 'customer_id', 'site_id', 'cutover_batch_id', 'activation_epoch_id', 'origin'], 'financial_provenance_native_unique');
            $this->foreign($table, ['cutover_batch_id', 'site_id'], 'receivable_cutover_batches', ['id', 'site_id'], 'financial_provenance_batch_fk');
            $this->foreign($table, ['cutover_batch_id', 'site_id', 'activation_epoch_id'], 'receivable_cutover_batches', ['id', 'site_id', 'activation_epoch_id'], 'financial_provenance_epoch_fk');
            $table->timestamps(6);
        });
        $this->check('customer_financial_provenance', 'financial_provenance_values_check', "origin IN ('NATIVE_NEW','LEGACY_IMPORT','PRE_CUTOVER_UNKNOWN') AND observed_financial_state IN ('NONE','PREPARING','LEGACY_FROZEN','ACTIVE') AND legacy_history_fingerprint REGEXP '^[0-9a-f]{64}$' AND CHAR_LENGTH(TRIM(source_note))>0 AND (origin<>'NATIVE_NEW' OR creation_command_id IS NOT NULL)");
        $this->check('customer_financial_provenance', 'financial_provenance_epoch_check', "((observed_financial_state='NONE' AND cutover_batch_id IS NULL AND activation_epoch_id IS NULL) OR (observed_financial_state IN ('PREPARING','LEGACY_FROZEN') AND cutover_batch_id IS NOT NULL AND activation_epoch_id IS NULL) OR (observed_financial_state='ACTIVE' AND cutover_batch_id IS NOT NULL AND activation_epoch_id IS NOT NULL))");

        Schema::create('customer_site_accounts', function (Blueprint $table): void {
            $this->uuid($table, 'id')->primary();
            $this->reference($table, 'customer_id', 'customers');
            $this->reference($table, 'site_id', 'sites');
            $table->decimal('balance', 20, 0)->default(0);
            $table->unsignedInteger('version')->default(1);
            $table->unsignedBigInteger('last_sequence')->default(0);
            $this->textKey($table, 'initialization_status', 24)->default('NOT_INITIALIZED');
            $this->textKey($table, 'initialization_origin', 24)->nullable();
            $this->reference($table, 'initialized_by', 'users', true);
            $table->dateTime('initialized_at', 6)->nullable();
            foreach (['cutover_batch_id', 'opening_receivable_id', 'native_provenance_id', 'native_activation_epoch_id'] as $name) {
                $this->uuid($table, $name)->nullable();
            }
            $this->textKey($table, 'native_provenance_origin', 32)->nullable();
            $table->unique(['customer_id', 'site_id'], 'customer_accounts_customer_site_unique');
            $table->unique(['id', 'customer_id', 'site_id'], 'customer_accounts_scope_unique');
            $this->foreign($table, ['cutover_batch_id', 'site_id'], 'receivable_cutover_batches', ['id', 'site_id'], 'customer_accounts_batch_fk');
            $this->foreign($table, ['native_provenance_id', 'customer_id', 'site_id', 'cutover_batch_id', 'native_activation_epoch_id', 'native_provenance_origin'], 'customer_financial_provenance', ['id', 'customer_id', 'site_id', 'cutover_batch_id', 'activation_epoch_id', 'origin'], 'customer_accounts_native_proof_fk');
            $table->timestamps(6);
        });
        $this->check('customer_site_accounts', 'customer_accounts_state_check', "balance>=0 AND version>=1 AND ((initialization_status='NOT_INITIALIZED' AND balance=0 AND last_sequence=0 AND initialization_origin IS NULL AND initialized_by IS NULL AND initialized_at IS NULL AND cutover_batch_id IS NULL AND opening_receivable_id IS NULL AND native_provenance_id IS NULL AND native_activation_epoch_id IS NULL AND native_provenance_origin IS NULL) OR (initialization_status='READY' AND initialization_origin IS NOT NULL AND initialized_by IS NOT NULL AND initialized_at IS NOT NULL AND cutover_batch_id IS NOT NULL AND ((initialization_origin='LEGACY_OPENING' AND opening_receivable_id IS NOT NULL AND native_provenance_id IS NULL AND native_activation_epoch_id IS NULL AND native_provenance_origin IS NULL) OR (initialization_origin='NEW_CUSTOMER_ZERO' AND native_provenance_id IS NOT NULL AND native_activation_epoch_id IS NOT NULL AND native_provenance_origin IS NOT NULL AND native_provenance_origin='NATIVE_NEW' AND opening_receivable_id IS NULL))))");

        Schema::create('opening_receivables', function (Blueprint $table): void {
            $this->uuid($table, 'id')->primary();
            $this->textKey($table, 'code', 64);
            $this->accountScope($table, 'opening_receivables');
            $this->uuid($table, 'cutover_batch_id');
            $this->foreign($table, ['cutover_batch_id', 'site_id'], 'receivable_cutover_batches', ['id', 'site_id'], 'opening_receivables_batch_fk');
            $table->dateTime('cutoff_at', 6);
            $this->textKey($table, 'legacy_basis_fingerprint', 64);
            $table->decimal('opening_amount', 20, 0);
            $table->text('source_note');
            $this->sourcePosting($table);
            $table->unique('account_id', 'opening_receivables_account_unique');
            $table->unique(['site_id', 'code'], 'opening_receivables_site_code_unique');
            $table->unique(['id', 'account_id', 'customer_id', 'site_id'], 'opening_receivables_scope_unique');
            $table->unique(['id', 'account_id', 'customer_id', 'site_id', 'cutover_batch_id'], 'opening_receivables_batch_scope_unique');
            $table->timestamps(6);
        });
        $this->check('opening_receivables', 'opening_receivables_values_check', "opening_amount>=0 AND status IN ('POSTING','POSTED') AND CHAR_LENGTH(TRIM(code))>0 AND CHAR_LENGTH(TRIM(source_note))>0 AND legacy_basis_fingerprint REGEXP '^[0-9a-f]{64}$'");
        Schema::table('customer_site_accounts', fn (Blueprint $table) => $this->foreign($table, ['opening_receivable_id', 'id', 'customer_id', 'site_id', 'cutover_batch_id'], 'opening_receivables', ['id', 'account_id', 'customer_id', 'site_id', 'cutover_batch_id'], 'customer_accounts_opening_fk'));

        Schema::create('receivable_adjustments', function (Blueprint $table): void {
            $this->uuid($table, 'id')->primary();
            $this->textKey($table, 'code', 64);
            $this->accountScope($table, 'receivable_adjustments');
            $this->shiftScope($table, 'receivable_adjustments');
            $table->decimal('signed_amount', 20, 0);
            $table->text('reason');
            $table->text('source_reference');
            $this->reference($table, 'approver_id', 'users');
            $table->dateTime('approved_at', 6);
            $this->sourcePosting($table);
            $table->unique(['site_id', 'code'], 'receivable_adjustments_site_code_unique');
            $table->unique(['id', 'account_id', 'customer_id', 'site_id'], 'receivable_adjustments_scope_unique');
            $table->timestamps(6);
        });
        $this->check('receivable_adjustments', 'receivable_adjustments_values_check', "signed_amount<>0 AND status IN ('POSTING','POSTED') AND CHAR_LENGTH(TRIM(code))>0 AND CHAR_LENGTH(TRIM(reason))>0 AND CHAR_LENGTH(TRIM(source_reference))>0");

        Schema::create('receivable_entries', function (Blueprint $table): void {
            $this->uuid($table, 'id')->primary();
            $this->accountScope($table, 'receivable_entries');
            $table->unsignedBigInteger('sequence');
            $this->textKey($table, 'entry_type', 32);
            foreach (['signed_amount', 'balance_before', 'balance_after'] as $name) {
                $table->decimal($name, 20, 0);
            }
            $this->textKey($table, 'source_type', 48);
            $this->uuid($table, 'source_id');
            $this->textKey($table, 'source_leg', 48);
            $this->uuid($table, 'opening_receivable_id')->nullable();
            $this->uuid($table, 'receivable_adjustment_id')->nullable();
            $this->reference($table, 'actor_id', 'users');
            $this->shiftScope($table, 'receivable_entries', true);
            $table->dateTime('posted_at', 6);
            $this->uuid($table, 'reversal_of_id')->nullable();
            $table->unique(['account_id', 'sequence'], 'receivable_entries_sequence_unique');
            $table->unique(['source_type', 'source_id', 'source_leg'], 'receivable_entries_source_leg_unique');
            $table->unique(['id', 'account_id', 'customer_id', 'site_id'], 'receivable_entries_scope_unique');
            $this->foreign($table, ['opening_receivable_id', 'account_id', 'customer_id', 'site_id'], 'opening_receivables', ['id', 'account_id', 'customer_id', 'site_id'], 'receivable_entries_opening_fk');
            $this->foreign($table, ['receivable_adjustment_id', 'account_id', 'customer_id', 'site_id'], 'receivable_adjustments', ['id', 'account_id', 'customer_id', 'site_id'], 'receivable_entries_adjustment_fk');
            $this->foreign($table, ['reversal_of_id', 'account_id', 'customer_id', 'site_id'], 'receivable_entries', ['id', 'account_id', 'customer_id', 'site_id'], 'receivable_entries_reversal_fk');
            $table->timestamps(6);
        });
        $this->check('receivable_entries', 'receivable_entries_values_check', "sequence>=1 AND balance_before>=0 AND balance_after>=0 AND balance_after=balance_before+signed_amount AND ((entry_type='OPENING' AND signed_amount>=0 AND shift_id IS NULL AND business_period_id IS NULL) OR (entry_type='ADJUSTMENT' AND signed_amount<>0 AND shift_id IS NOT NULL AND business_period_id IS NOT NULL))");
        $this->check('receivable_entries', 'receivable_entries_source_check', "((source_type='OPENING_RECEIVABLE' AND source_leg='OPENING' AND entry_type='OPENING' AND opening_receivable_id IS NOT NULL AND opening_receivable_id=source_id AND receivable_adjustment_id IS NULL) OR (source_type='RECEIVABLE_ADJUSTMENT' AND source_leg='ADJUSTMENT' AND entry_type='ADJUSTMENT' AND receivable_adjustment_id IS NOT NULL AND receivable_adjustment_id=source_id AND opening_receivable_id IS NULL))");
        $this->check('receivable_entries', 'receivable_entries_reversal_check', 'reversal_of_id IS NULL OR reversal_of_id<>id');

        Schema::create('cash_sources', function (Blueprint $table): void {
            $this->uuid($table, 'id')->primary();
            $this->reference($table, 'site_id', 'sites');
            $this->textKey($table, 'code', 64);
            $this->textKey($table, 'source_kind', 32);
            $table->decimal('confirmed_amount', 20, 0);
            $this->reference($table, 'giver_id', 'users', true);
            $this->reference($table, 'receiver_id', 'users');
            $this->reference($table, 'confirmed_by', 'users');
            $table->dateTime('confirmed_at', 6);
            $table->text('evidence_note');
            $this->textKey($table, 'status', 20)->default('CONFIRMED');
            $table->unsignedInteger('version')->default(1);
            $this->uuid($table, 'intended_shift_id')->nullable();
            $this->uuid($table, 'intended_business_period_id')->nullable();
            $this->foreign($table, ['site_id', 'intended_shift_id', 'intended_business_period_id'], 'shifts', ['site_id', 'id', 'business_period_id'], 'cash_sources_intended_shift_fk');
            $this->reference($table, 'request_result_id', 'request_results', true);
            $table->unique(['site_id', 'code'], 'cash_sources_site_code_unique');
            $table->unique(['id', 'site_id'], 'cash_sources_scope_unique');
            $table->timestamps(6);
        });
        $this->check('cash_sources', 'cash_sources_values_check', "status='CONFIRMED' AND version=1 AND confirmed_by=receiver_id AND CHAR_LENGTH(TRIM(code))>0 AND CHAR_LENGTH(TRIM(evidence_note))>0 AND ((source_kind='MANAGER_FUNDING_RECEIPT' AND confirmed_amount>0 AND giver_id IS NOT NULL AND intended_shift_id IS NULL AND intended_business_period_id IS NULL) OR (source_kind='ZERO_OPENING_COUNT' AND confirmed_amount=0 AND giver_id IS NULL AND intended_shift_id IS NOT NULL AND intended_business_period_id IS NOT NULL))");

        Schema::create('cash_sessions', function (Blueprint $table): void {
            $this->uuid($table, 'id')->primary();
            $this->reference($table, 'site_id', 'sites');
            $this->shiftScope($table, 'cash_sessions');
            $this->textKey($table, 'expected_operating_mode', 24)->default('STOCK_AND_CASH');
            $this->foreign($table, ['site_id', 'shift_id', 'business_period_id', 'expected_operating_mode'], 'shifts', ['site_id', 'id', 'business_period_id', 'operating_mode'], 'cash_sessions_shift_mode_fk');
            $this->reference($table, 'responsible_user_id', 'users');
            $this->textKey($table, 'state', 20)->default('POSTING');
            $table->decimal('opening_amount', 20, 0);
            $table->decimal('posted_balance', 20, 0)->default(0);
            $table->unsignedBigInteger('last_sequence')->default(0);
            $table->unsignedInteger('version')->default(1);
            $this->uuid($table, 'opening_event_id')->nullable();
            $this->textKey($table, 'opening_event_type', 24)->default('OPENING');
            $this->reference($table, 'opened_by', 'users');
            $table->dateTime('opened_at', 6);
            $this->reference($table, 'closed_by', 'users', true);
            $table->dateTime('closed_at', 6)->nullable();
            $table->unique('shift_id', 'cash_sessions_shift_unique');
            $table->unique(['id', 'site_id', 'shift_id', 'business_period_id'], 'cash_sessions_scope_unique');
            $table->timestamps(6);
        });
        $this->check('cash_sessions', 'cash_sessions_values_check', "expected_operating_mode='STOCK_AND_CASH' AND opening_event_type='OPENING' AND opening_amount>=0 AND posted_balance>=0 AND version>=1 AND ((state='POSTING' AND opening_event_id IS NULL) OR (state IN ('OPEN','COUNTING','CLOSED') AND opening_event_id IS NOT NULL AND last_sequence>=1))");
        $this->check('cash_sessions', 'cash_sessions_closed_check', "((state='CLOSED' AND closed_by IS NOT NULL AND closed_at IS NOT NULL AND closed_at>=opened_at) OR (state<>'CLOSED' AND closed_by IS NULL AND closed_at IS NULL))");

        Schema::create('cash_source_uses', function (Blueprint $table): void {
            $this->uuid($table, 'id')->primary();
            $this->uuid($table, 'cash_source_id');
            $this->uuid($table, 'site_id');
            $this->uuid($table, 'cash_session_id');
            $this->uuid($table, 'shift_id');
            $this->uuid($table, 'business_period_id');
            $this->textKey($table, 'purpose', 24);
            $table->decimal('amount', 20, 0);
            $this->textKey($table, 'status', 20)->default('POSTING');
            $this->uuid($table, 'cash_event_id')->nullable();
            $this->reference($table, 'actor_id', 'users');
            $table->dateTime('posted_at', 6);
            $table->unique('cash_source_id', 'cash_source_uses_once_unique');
            $table->unique(['id', 'cash_session_id', 'site_id', 'shift_id', 'business_period_id'], 'cash_source_uses_scope_unique');
            $this->foreign($table, ['cash_source_id', 'site_id'], 'cash_sources', ['id', 'site_id'], 'cash_source_uses_source_fk');
            $this->foreign($table, ['cash_session_id', 'site_id', 'shift_id', 'business_period_id'], 'cash_sessions', ['id', 'site_id', 'shift_id', 'business_period_id'], 'cash_source_uses_session_fk');
            $table->timestamps(6);
        });
        $this->check('cash_source_uses', 'cash_source_uses_values_check', "((purpose='OPENING' AND amount>=0) OR (purpose='FUNDING' AND amount>0)) AND ((status='POSTING' AND cash_event_id IS NULL) OR (status='POSTED' AND cash_event_id IS NOT NULL))");

        Schema::create('cash_events', function (Blueprint $table): void {
            $this->uuid($table, 'id')->primary();
            foreach (['cash_session_id', 'site_id', 'shift_id', 'business_period_id'] as $name) {
                $this->uuid($table, $name);
            }
            $table->unsignedBigInteger('sequence');
            $this->textKey($table, 'event_type', 24);
            $table->decimal('signed_amount', 20, 0);
            $this->textKey($table, 'source_type', 48);
            $this->uuid($table, 'source_id');
            $this->uuid($table, 'cash_source_use_id')->nullable();
            $this->reference($table, 'actor_id', 'users');
            $table->dateTime('event_at', 6);
            $table->dateTime('posted_at', 6);
            $table->unique(['cash_session_id', 'sequence'], 'cash_events_sequence_unique');
            $table->unique(['source_type', 'source_id', 'event_type'], 'cash_events_source_unique');
            $table->unique(['id', 'cash_session_id', 'site_id', 'shift_id', 'business_period_id'], 'cash_events_scope_unique');
            $table->unique(['id', 'cash_session_id', 'site_id', 'shift_id', 'business_period_id', 'event_type'], 'cash_events_type_scope_unique');
            $this->foreign($table, ['cash_session_id', 'site_id', 'shift_id', 'business_period_id'], 'cash_sessions', ['id', 'site_id', 'shift_id', 'business_period_id'], 'cash_events_session_fk');
            $this->foreign($table, ['cash_source_use_id', 'cash_session_id', 'site_id', 'shift_id', 'business_period_id'], 'cash_source_uses', ['id', 'cash_session_id', 'site_id', 'shift_id', 'business_period_id'], 'cash_events_funding_use_fk');
            $table->timestamps(6);
        });
        $this->check('cash_events', 'cash_events_values_check', "sequence>=1 AND ((event_type='OPENING' AND signed_amount>=0 AND source_type='CASH_SESSION' AND source_id=cash_session_id AND cash_source_use_id IS NULL) OR (event_type='FUNDING' AND signed_amount>0 AND source_type='CASH_SOURCE_USE' AND cash_source_use_id IS NOT NULL AND source_id=cash_source_use_id))");
        Schema::table('cash_source_uses', fn (Blueprint $table) => $this->foreign($table, ['cash_event_id', 'cash_session_id', 'site_id', 'shift_id', 'business_period_id', 'purpose'], 'cash_events', ['id', 'cash_session_id', 'site_id', 'shift_id', 'business_period_id', 'event_type'], 'cash_source_uses_event_fk'));
        Schema::table('cash_sessions', fn (Blueprint $table) => $this->foreign($table, ['opening_event_id', 'id', 'site_id', 'shift_id', 'business_period_id', 'opening_event_type'], 'cash_events', ['id', 'cash_session_id', 'site_id', 'shift_id', 'business_period_id', 'event_type'], 'cash_sessions_opening_event_fk'));
    }

    public function down(): void
    {
        // Complete preflight BEFORE any DROP/ALTER: even zero-value history matters.
        foreach (self::TABLES as $table) {
            if (Schema::hasTable($table) && DB::table($table)->exists()) {
                throw new RuntimeException('Refuse downgrade with payments foundation data; restore the reviewed pre-migration backup instead.');
            }
        }
        Schema::table('cash_sessions', fn (Blueprint $table) => $table->dropForeign('cash_sessions_opening_event_fk'));
        Schema::table('cash_source_uses', fn (Blueprint $table) => $table->dropForeign('cash_source_uses_event_fk'));
        Schema::table('customer_site_accounts', fn (Blueprint $table) => $table->dropForeign('customer_accounts_opening_fk'));
        foreach (array_reverse(self::TABLES) as $table) {
            Schema::drop($table);
        }
        Schema::table('shift_close_snapshots', fn (Blueprint $table) => $table->dropUnique('close_snapshots_financial_scope_unique'));
        Schema::table('shifts', fn (Blueprint $table) => $table->dropUnique('shifts_cash_mode_scope_unique'));
    }

    private function uuid(Blueprint $table, string $name): ColumnDefinition
    {
        return $table->char($name, 36)->charset('ascii')->collation('ascii_bin');
    }

    private function textKey(Blueprint $table, string $name, int $length): ColumnDefinition
    {
        return $table->string($name, $length)->charset('ascii')->collation('ascii_bin');
    }

    private function reference(Blueprint $table, string $name, string $parent, bool $nullable = false): ColumnDefinition
    {
        $column = $this->uuid($table, $name)->nullable($nullable);
        $this->foreign($table, [$name], $parent, ['id'], $table->getTable().'_'.$name.'_fk');

        return $column;
    }

    /**
     * @param  list<string>  $columns
     * @param  list<string>  $references
     */
    private function foreign(Blueprint $table, array $columns, string $parent, array $references, string $name): void
    {
        $table->foreign($columns, $name)->references($references)->on($parent)->restrictOnDelete()->restrictOnUpdate();
    }

    private function accountScope(Blueprint $table, string $prefix): void
    {
        foreach (['account_id', 'customer_id', 'site_id'] as $name) {
            $this->uuid($table, $name);
        }
        $this->foreign($table, ['account_id', 'customer_id', 'site_id'], 'customer_site_accounts', ['id', 'customer_id', 'site_id'], $prefix.'_account_fk');
    }

    private function shiftScope(Blueprint $table, string $prefix, bool $nullable = false): void
    {
        $this->uuid($table, 'shift_id')->nullable($nullable);
        $this->uuid($table, 'business_period_id')->nullable($nullable);
        $this->foreign($table, ['site_id', 'shift_id', 'business_period_id'], 'shifts', ['site_id', 'id', 'business_period_id'], $prefix.'_shift_fk');
    }

    private function sourcePosting(Blueprint $table): void
    {
        $this->textKey($table, 'status', 20)->default('POSTING');
        $this->reference($table, 'posted_by', 'users');
        $table->dateTime('posted_at', 6);
        $this->reference($table, 'request_result_id', 'request_results', true);
    }

    private function check(string $table, string $name, string $expression): void
    {
        DB::statement('ALTER TABLE `'.$table.'` ADD CONSTRAINT `'.$name.'` CHECK ('.$expression.')');
    }
};
