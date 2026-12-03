<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Database\Schema\ColumnDefinition;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const TABLES = ['payment_receipts', 'receipt_components', 'sale_settlement_snapshots'];

    private const OLD_ENTRY_VALUES = "sequence>=1 AND balance_before>=0 AND balance_after>=0 AND balance_after=balance_before+signed_amount AND ((entry_type='OPENING' AND signed_amount>=0 AND shift_id IS NULL AND business_period_id IS NULL) OR (entry_type='ADJUSTMENT' AND signed_amount<>0 AND shift_id IS NOT NULL AND business_period_id IS NOT NULL))";

    private const OLD_ENTRY_SOURCE = "((source_type='OPENING_RECEIVABLE' AND source_leg='OPENING' AND entry_type='OPENING' AND opening_receivable_id IS NOT NULL AND opening_receivable_id=source_id AND receivable_adjustment_id IS NULL) OR (source_type='RECEIVABLE_ADJUSTMENT' AND source_leg='ADJUSTMENT' AND entry_type='ADJUSTMENT' AND receivable_adjustment_id IS NOT NULL AND receivable_adjustment_id=source_id AND opening_receivable_id IS NULL))";

    private const OLD_CASH_VALUES = "sequence>=1 AND ((event_type='OPENING' AND signed_amount>=0 AND source_type='CASH_SESSION' AND source_id=cash_session_id AND cash_source_use_id IS NULL) OR (event_type='FUNDING' AND signed_amount>0 AND source_type='CASH_SOURCE_USE' AND cash_source_use_id IS NOT NULL AND source_id=cash_source_use_id))";

    public function up(): void
    {
        Schema::table('sales', function (Blueprint $table): void {
            $table->unique(['id', 'site_id', 'shift_id', 'business_period_id', 'sale_kind'], 'sales_payment_scope_unique');
            $table->unique(['id', 'customer_id', 'site_id', 'shift_id', 'business_period_id'], 'sales_payment_customer_unique');
        });
        Schema::create('payment_receipts', function (Blueprint $table): void {
            $this->uuid($table, 'id')->primary();
            $this->key($table, 'code', 64)->unique();
            $this->key($table, 'kind', 24);
            $this->key($table, 'method', 16)->default('CASH');
            $this->sessionScope($table, 'receipts');
            $this->key($table, 'sale_kind_context', 20);
            foreach (['sale_id', 'customer_id', 'account_id', 'cash_event_id', 'debt_entry_id'] as $name) {
                $this->uuid($table, $name)->nullable();
            }
            foreach (['amount_tendered', 'change_amount', 'retained_amount', 'debt_before', 'debt_after'] as $name) {
                $table->decimal($name, 20, 0);
            }
            foreach (['account_version_before', 'account_version_after'] as $name) {
                $table->unsignedInteger($name)->nullable();
            }
            $table->dateTime('received_at', 6);
            $this->actorAndClaim($table, 'posted_by');
            $this->key($table, 'cash_event_type', 24)->default('CUSTOMER_RECEIPT');
            $table->text('notes')->nullable();
            $table->timestamps(6);
            $table->unique('sale_id', 'receipts_original_sale_unique');
            $table->unique('cash_event_id', 'receipts_cash_event_unique');
            $table->unique('debt_entry_id', 'receipts_debt_entry_unique');
            $table->unique('request_result_id', 'receipts_request_unique');
            $table->unique(['id', 'site_id'], 'receipts_site_unique');
            $table->unique(['id', 'kind', 'sale_kind_context'], 'receipts_component_context_unique');
            $table->unique(['id', 'cash_session_id', 'site_id', 'shift_id', 'business_period_id'], 'receipts_session_unique');
            $table->unique(['id', 'account_id', 'customer_id', 'site_id', 'shift_id', 'business_period_id'], 'receipts_account_unique');
            $table->unique(['id', 'sale_id', 'site_id', 'shift_id', 'business_period_id', 'cash_session_id', 'kind', 'sale_kind_context'], 'receipts_checkout_scope_unique');
            $table->unique(['id', 'customer_id', 'site_id', 'shift_id', 'business_period_id'], 'receipts_customer_unique');
            $this->foreign($table, ['sale_id', 'site_id', 'shift_id', 'business_period_id', 'sale_kind_context'], 'sales', ['id', 'site_id', 'shift_id', 'business_period_id', 'sale_kind'], 'receipts_sale_scope_fk');
            $this->foreign($table, ['sale_id', 'customer_id', 'site_id', 'shift_id', 'business_period_id'], 'sales', ['id', 'customer_id', 'site_id', 'shift_id', 'business_period_id'], 'receipts_sale_customer_fk');
            $this->foreign($table, ['account_id', 'customer_id', 'site_id'], 'customer_site_accounts', ['id', 'customer_id', 'site_id'], 'receipts_account_fk');
            $this->foreign($table, ['customer_id'], 'customers', ['id'], 'receipts_customer_fk');
        });
        $this->check('payment_receipts', 'receipts_values_check', "version=1 AND method='CASH' AND cash_event_type='CUSTOMER_RECEIPT' AND CHAR_LENGTH(TRIM(code))>0 AND retained_amount>0 AND amount_tendered>=0 AND change_amount>=0 AND amount_tendered=change_amount+retained_amount AND debt_before>=0 AND debt_after>=0");
        $this->check('payment_receipts', 'receipts_kind_check', "((kind='CHECKOUT' AND sale_id IS NOT NULL AND sale_kind_context IN ('RETAIL','WHOLESALE')) OR (kind='DEBT_COLLECTION' AND sale_id IS NULL AND sale_kind_context='NONE' AND customer_id IS NOT NULL AND account_id IS NOT NULL))");
        $this->check('payment_receipts', 'receipts_account_check', "((sale_kind_context='RETAIL' AND account_id IS NULL AND account_version_before IS NULL AND account_version_after IS NULL AND debt_before=0 AND debt_after=0 AND debt_entry_id IS NULL) OR (sale_kind_context IN ('WHOLESALE','NONE') AND customer_id IS NOT NULL AND account_id IS NOT NULL AND account_version_before IS NOT NULL AND account_version_before>=1 AND account_version_after IS NOT NULL AND account_version_after>=account_version_before))");
        $this->check('payment_receipts', 'receipts_posting_check', "((status='POSTING' AND cash_event_id IS NULL AND debt_entry_id IS NULL) OR (status='POSTED' AND cash_event_id IS NOT NULL AND (kind<>'DEBT_COLLECTION' OR debt_entry_id IS NOT NULL)))");

        Schema::create('receipt_components', function (Blueprint $table): void {
            $this->uuid($table, 'id')->primary();
            $this->uuid($table, 'receipt_id');
            $this->key($table, 'receipt_kind', 24);
            $this->key($table, 'sale_kind_context', 20);
            $this->key($table, 'kind', 24);
            $table->decimal('amount', 20, 0);
            $table->timestamps(6);
            $table->unique(['receipt_id', 'kind'], 'receipt_components_kind_unique');
            $this->foreign($table, ['receipt_id', 'receipt_kind', 'sale_kind_context'], 'payment_receipts', ['id', 'kind', 'sale_kind_context'], 'receipt_components_header_fk');
        });
        $this->check('receipt_components', 'receipt_components_kind_check', "amount>0 AND ((kind='CURRENT_SALE' AND receipt_kind='CHECKOUT' AND sale_kind_context IN ('RETAIL','WHOLESALE')) OR (kind='DEBT_COLLECTION' AND ((receipt_kind='CHECKOUT' AND sale_kind_context='WHOLESALE') OR (receipt_kind='DEBT_COLLECTION' AND sale_kind_context='NONE'))))");

        Schema::create('sale_settlement_snapshots', function (Blueprint $table): void {
            $this->uuid($table, 'id')->primary();
            $this->uuid($table, 'sale_id');
            $this->sessionScope($table, 'settlements');
            $this->key($table, 'sale_kind', 20);
            foreach (['customer_id', 'account_id', 'receipt_id', 'credit_entry_id'] as $name) {
                $this->uuid($table, $name)->nullable();
            }
            $this->key($table, 'receipt_kind', 24)->default('CHECKOUT');
            foreach (['total_at_checkout', 'amount_tendered', 'change_amount', 'retained_amount', 'paid_at_checkout', 'debt_added_at_checkout', 'debt_collection_amount', 'debt_before', 'debt_after'] as $name) {
                $table->decimal($name, 20, 0);
            }
            foreach (['account_version_before', 'account_version_after'] as $name) {
                $table->unsignedInteger($name)->nullable();
            }
            foreach (['cash_session_version_before', 'cash_session_version_after'] as $name) {
                $table->unsignedInteger($name);
            }
            $this->key($table, 'preview_fingerprint', 64);
            $this->actorAndClaim($table, 'actor_id');
            $table->timestamps(6);
            $table->unique('sale_id', 'settlements_original_sale_unique');
            $table->unique('receipt_id', 'settlements_receipt_unique');
            $table->unique('credit_entry_id', 'settlements_credit_entry_unique');
            $table->unique('request_result_id', 'settlements_request_unique');
            $table->unique(['id', 'account_id', 'customer_id', 'site_id', 'shift_id', 'business_period_id'], 'settlements_account_unique');
            $this->foreign($table, ['sale_id', 'site_id', 'shift_id', 'business_period_id', 'sale_kind'], 'sales', ['id', 'site_id', 'shift_id', 'business_period_id', 'sale_kind'], 'settlements_sale_scope_fk');
            $this->foreign($table, ['sale_id', 'customer_id', 'site_id', 'shift_id', 'business_period_id'], 'sales', ['id', 'customer_id', 'site_id', 'shift_id', 'business_period_id'], 'settlements_sale_customer_fk');
            $this->foreign($table, ['account_id', 'customer_id', 'site_id'], 'customer_site_accounts', ['id', 'customer_id', 'site_id'], 'settlements_account_fk');
            $this->foreign($table, ['customer_id'], 'customers', ['id'], 'settlements_customer_fk');
            $this->foreign($table, ['receipt_id', 'sale_id', 'site_id', 'shift_id', 'business_period_id', 'cash_session_id', 'receipt_kind', 'sale_kind'], 'payment_receipts', ['id', 'sale_id', 'site_id', 'shift_id', 'business_period_id', 'cash_session_id', 'kind', 'sale_kind_context'], 'settlements_receipt_scope_fk');
            $this->foreign($table, ['receipt_id', 'customer_id', 'site_id', 'shift_id', 'business_period_id'], 'payment_receipts', ['id', 'customer_id', 'site_id', 'shift_id', 'business_period_id'], 'settlements_receipt_customer_fk');
        });
        $this->check('sale_settlement_snapshots', 'settlements_amount_check', 'total_at_checkout>=0 AND amount_tendered>=0 AND change_amount>=0 AND retained_amount>=0 AND paid_at_checkout>=0 AND debt_added_at_checkout>=0 AND debt_collection_amount>=0 AND debt_before>=0 AND debt_after>=0 AND total_at_checkout=paid_at_checkout+debt_added_at_checkout AND retained_amount=paid_at_checkout+debt_collection_amount AND amount_tendered=change_amount+retained_amount AND debt_after=debt_before+debt_added_at_checkout-debt_collection_amount AND (debt_added_at_checkout=0 OR debt_collection_amount=0)');
        $this->check('sale_settlement_snapshots', 'settlements_scope_check', "version=1 AND receipt_kind='CHECKOUT' AND ((retained_amount=0 AND receipt_id IS NULL) OR (retained_amount>0 AND receipt_id IS NOT NULL)) AND ((sale_kind='RETAIL' AND account_id IS NULL AND account_version_before IS NULL AND account_version_after IS NULL AND debt_before=0 AND debt_after=0 AND debt_added_at_checkout=0 AND debt_collection_amount=0 AND paid_at_checkout=total_at_checkout) OR (sale_kind='WHOLESALE' AND customer_id IS NOT NULL AND account_id IS NOT NULL AND account_version_before IS NOT NULL AND account_version_before>=1 AND account_version_after IS NOT NULL AND account_version_after=account_version_before+(debt_added_at_checkout>0 OR debt_collection_amount>0)))");
        $this->check('sale_settlement_snapshots', 'settlements_posting_check', "cash_session_version_before>=1 AND cash_session_version_after=cash_session_version_before+(retained_amount>0) AND CHAR_LENGTH(preview_fingerprint)=64 AND preview_fingerprint REGEXP '^[0-9a-f]{64}$' AND ((status='POSTING' AND credit_entry_id IS NULL) OR (status='POSTED' AND ((debt_added_at_checkout=0 AND credit_entry_id IS NULL) OR (debt_added_at_checkout>0 AND credit_entry_id IS NOT NULL))))");

        Schema::table('receivable_entries', function (Blueprint $table): void {
            $this->uuid($table, 'sale_settlement_snapshot_id')->nullable();
            $this->uuid($table, 'payment_receipt_id')->nullable();
            $table->index(['sale_settlement_snapshot_id', 'account_id', 'customer_id', 'site_id', 'shift_id', 'business_period_id'], 'entries_settlement_source_index');
            $table->index(['payment_receipt_id', 'account_id', 'customer_id', 'site_id', 'shift_id', 'business_period_id'], 'entries_receipt_source_index');
            $this->foreign($table, ['sale_settlement_snapshot_id', 'account_id', 'customer_id', 'site_id', 'shift_id', 'business_period_id'], 'sale_settlement_snapshots', ['id', 'account_id', 'customer_id', 'site_id', 'shift_id', 'business_period_id'], 'entries_settlement_source_fk');
            $this->foreign($table, ['payment_receipt_id', 'account_id', 'customer_id', 'site_id', 'shift_id', 'business_period_id'], 'payment_receipts', ['id', 'account_id', 'customer_id', 'site_id', 'shift_id', 'business_period_id'], 'entries_receipt_source_fk');
            $table->unique(['id', 'sale_settlement_snapshot_id', 'account_id', 'customer_id', 'site_id', 'shift_id', 'business_period_id'], 'entries_settlement_backref_unique');
            $table->unique(['id', 'payment_receipt_id', 'account_id', 'customer_id', 'site_id', 'shift_id', 'business_period_id'], 'entries_receipt_backref_unique');
        });
        Schema::table('cash_events', function (Blueprint $table): void {
            $this->uuid($table, 'payment_receipt_id')->nullable();
            $table->index(['payment_receipt_id', 'cash_session_id', 'site_id', 'shift_id', 'business_period_id'], 'cash_events_receipt_source_index');
            $this->foreign($table, ['payment_receipt_id', 'cash_session_id', 'site_id', 'shift_id', 'business_period_id'], 'payment_receipts', ['id', 'cash_session_id', 'site_id', 'shift_id', 'business_period_id'], 'cash_events_receipt_source_fk');
            $table->unique(['id', 'payment_receipt_id', 'cash_session_id', 'site_id', 'shift_id', 'business_period_id', 'event_type'], 'cash_events_receipt_backref_unique');
        });
        $this->replaceEntryChecks(false);
        $this->replaceCashCheck(false);
        Schema::table('payment_receipts', function (Blueprint $table): void {
            $this->foreign($table, ['cash_event_id', 'id', 'cash_session_id', 'site_id', 'shift_id', 'business_period_id', 'cash_event_type'], 'cash_events', ['id', 'payment_receipt_id', 'cash_session_id', 'site_id', 'shift_id', 'business_period_id', 'event_type'], 'receipts_cash_event_backref_fk');
            $this->foreign($table, ['debt_entry_id', 'id', 'account_id', 'customer_id', 'site_id', 'shift_id', 'business_period_id'], 'receivable_entries', ['id', 'payment_receipt_id', 'account_id', 'customer_id', 'site_id', 'shift_id', 'business_period_id'], 'receipts_debt_entry_backref_fk');
        });
        Schema::table('sale_settlement_snapshots', fn (Blueprint $table) => $this->foreign($table, ['credit_entry_id', 'id', 'account_id', 'customer_id', 'site_id', 'shift_id', 'business_period_id'], 'receivable_entries', ['id', 'sale_settlement_snapshot_id', 'account_id', 'customer_id', 'site_id', 'shift_id', 'business_period_id'], 'settlements_credit_entry_backref_fk'));
    }

    public function down(): void
    {
        // History including a zero-total snapshot blocks every DDL below.
        foreach (self::TABLES as $table) {
            if (DB::table($table)->exists()) {
                throw new RuntimeException('Refuse M09 downgrade with checkout/receipt history; restore the reviewed backup instead.');
            }
        }
        if (DB::table('receivable_entries')->whereIn('source_type', ['PAYMENT_RECEIPT', 'SALE_SETTLEMENT_SNAPSHOT'])->orWhereNotNull('payment_receipt_id')->orWhereNotNull('sale_settlement_snapshot_id')->exists()
            || DB::table('cash_events')->where('source_type', 'PAYMENT_RECEIPT')->orWhereNotNull('payment_receipt_id')->exists()) {
            throw new RuntimeException('Refuse M09 downgrade with typed ledger history.');
        }
        Schema::table('payment_receipts', function (Blueprint $table): void {
            $table->dropForeign('receipts_cash_event_backref_fk');
            $table->dropForeign('receipts_debt_entry_backref_fk');
        });
        Schema::table('sale_settlement_snapshots', fn (Blueprint $table) => $table->dropForeign('settlements_credit_entry_backref_fk'));
        Schema::table('receivable_entries', function (Blueprint $table): void {
            $table->dropForeign('entries_settlement_source_fk');
            $table->dropForeign('entries_receipt_source_fk');
            $table->dropIndex('entries_settlement_source_index');
            $table->dropIndex('entries_receipt_source_index');
            $table->dropUnique('entries_settlement_backref_unique');
            $table->dropUnique('entries_receipt_backref_unique');
        });
        Schema::table('cash_events', function (Blueprint $table): void {
            $table->dropForeign('cash_events_receipt_source_fk');
            $table->dropIndex('cash_events_receipt_source_index');
            $table->dropUnique('cash_events_receipt_backref_unique');
        });
        $this->replaceEntryChecks(true);
        $this->replaceCashCheck(true);
        Schema::table('receivable_entries', fn (Blueprint $table) => $table->dropColumn(['sale_settlement_snapshot_id', 'payment_receipt_id']));
        Schema::table('cash_events', fn (Blueprint $table) => $table->dropColumn('payment_receipt_id'));
        foreach (array_reverse(self::TABLES) as $table) {
            Schema::drop($table);
        }
        Schema::table('sales', function (Blueprint $table): void {
            $table->dropUnique('sales_payment_scope_unique');
            $table->dropUnique('sales_payment_customer_unique');
        });
    }

    private function replaceEntryChecks(bool $legacy): void
    {
        $values = $legacy ? self::OLD_ENTRY_VALUES : "sequence>=1 AND balance_before>=0 AND balance_after>=0 AND balance_after=balance_before+signed_amount AND ((entry_type='OPENING' AND signed_amount>=0 AND shift_id IS NULL AND business_period_id IS NULL) OR (entry_type='ADJUSTMENT' AND signed_amount<>0 AND shift_id IS NOT NULL AND business_period_id IS NOT NULL) OR (entry_type='SALE_CREDIT' AND signed_amount>0 AND shift_id IS NOT NULL AND business_period_id IS NOT NULL) OR (entry_type='DEBT_COLLECTION' AND signed_amount<0 AND shift_id IS NOT NULL AND business_period_id IS NOT NULL))";
        $source = $legacy ? self::OLD_ENTRY_SOURCE : "((source_type='OPENING_RECEIVABLE' AND source_leg='OPENING' AND entry_type='OPENING' AND opening_receivable_id IS NOT NULL AND opening_receivable_id=source_id AND receivable_adjustment_id IS NULL AND sale_settlement_snapshot_id IS NULL AND payment_receipt_id IS NULL) OR (source_type='RECEIVABLE_ADJUSTMENT' AND source_leg='ADJUSTMENT' AND entry_type='ADJUSTMENT' AND receivable_adjustment_id IS NOT NULL AND receivable_adjustment_id=source_id AND opening_receivable_id IS NULL AND sale_settlement_snapshot_id IS NULL AND payment_receipt_id IS NULL) OR (source_type='SALE_SETTLEMENT_SNAPSHOT' AND source_leg='SALE_CREDIT' AND entry_type='SALE_CREDIT' AND sale_settlement_snapshot_id IS NOT NULL AND sale_settlement_snapshot_id=source_id AND opening_receivable_id IS NULL AND receivable_adjustment_id IS NULL AND payment_receipt_id IS NULL AND reversal_of_id IS NULL) OR (source_type='PAYMENT_RECEIPT' AND source_leg='DEBT_COLLECTION' AND entry_type='DEBT_COLLECTION' AND payment_receipt_id IS NOT NULL AND payment_receipt_id=source_id AND opening_receivable_id IS NULL AND receivable_adjustment_id IS NULL AND sale_settlement_snapshot_id IS NULL AND reversal_of_id IS NULL))";
        DB::statement('ALTER TABLE receivable_entries DROP CHECK receivable_entries_values_check, DROP CHECK receivable_entries_source_check, ADD CONSTRAINT receivable_entries_values_check CHECK ('.$values.'), ADD CONSTRAINT receivable_entries_source_check CHECK ('.$source.')');
    }

    private function replaceCashCheck(bool $legacy): void
    {
        $values = $legacy ? self::OLD_CASH_VALUES : "sequence>=1 AND ((event_type='OPENING' AND signed_amount>=0 AND source_type='CASH_SESSION' AND source_id=cash_session_id AND cash_source_use_id IS NULL AND payment_receipt_id IS NULL) OR (event_type='FUNDING' AND signed_amount>0 AND source_type='CASH_SOURCE_USE' AND cash_source_use_id IS NOT NULL AND source_id=cash_source_use_id AND payment_receipt_id IS NULL) OR (event_type='CUSTOMER_RECEIPT' AND signed_amount>0 AND source_type='PAYMENT_RECEIPT' AND payment_receipt_id IS NOT NULL AND source_id=payment_receipt_id AND cash_source_use_id IS NULL))";
        DB::statement('ALTER TABLE cash_events DROP CHECK cash_events_values_check, ADD CONSTRAINT cash_events_values_check CHECK ('.$values.')');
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
    private function foreign(Blueprint $table, array $columns, string $parent, array $references, string $name): void
    {
        $table->foreign($columns, $name)->references($references)->on($parent)->restrictOnDelete()->restrictOnUpdate();
    }

    private function sessionScope(Blueprint $table, string $prefix): void
    {
        foreach (['site_id', 'shift_id', 'business_period_id', 'cash_session_id'] as $name) {
            $this->uuid($table, $name);
        }
        $this->foreign($table, ['cash_session_id', 'site_id', 'shift_id', 'business_period_id'], 'cash_sessions', ['id', 'site_id', 'shift_id', 'business_period_id'], $prefix.'_session_fk');
    }

    private function actorAndClaim(Blueprint $table, string $actorColumn): void
    {
        $this->uuid($table, $actorColumn);
        $this->foreign($table, [$actorColumn], 'users', ['id'], $actorColumn.'_'.substr($table->getTable(), 0, 20).'_fk');
        $this->uuid($table, 'request_result_id');
        $this->foreign($table, ['request_result_id'], 'request_results', ['id'], substr($table->getTable(), 0, 24).'_request_fk');
        $table->dateTime('posted_at', 6);
        $this->key($table, 'status', 20)->default('POSTING');
        $table->unsignedInteger('version')->default(1);
    }

    private function check(string $table, string $name, string $expression): void
    {
        DB::statement('ALTER TABLE '.$table.' ADD CONSTRAINT '.$name.' CHECK ('.$expression.')');
    }
};
