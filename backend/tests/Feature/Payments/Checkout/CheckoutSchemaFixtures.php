<?php

namespace Tests\Feature\Payments\Checkout;

use App\Models\RequestResult;
use App\Models\Sale;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Feature\Payments\Opening\SchemaFixtures;

/** Physical-constraint fixtures only; these rows do not claim business-action proof. */
trait CheckoutSchemaFixtures
{
    use SchemaFixtures;

    protected string $schemaAccount;

    protected array $schemaSession;

    protected function checkoutSchemaFixture(): void
    {
        $this->schemaFixture();
        $this->schemaAccount = $this->account();
        $this->opening($this->schemaAccount, $this->batch(), '1000000', true);
        $this->schemaSession = $this->schemaCashSession();
        $source = $this->source('0', $this->schemaSession['shift']);
        $use = $this->useSource($this->schemaSession, $source, '0');
        $event = $this->event($this->schemaSession, '0');
        DB::table('cash_source_uses')->where('id', $use)->update(['status' => 'POSTED', 'cash_event_id' => $event]);
        DB::table('cash_sessions')->where('id', $this->schemaSession['id'])->update(['state' => 'OPEN', 'opening_event_id' => $event, 'last_sequence' => 1]);
    }

    protected function checkoutSchemaRequest(string $operation = 'sales.post'): string
    {
        return RequestResult::query()->create(['operation' => $operation, 'request_key' => 'schema-'.Str::uuid(), 'actor_user_id' => $this->actor->id,
            'site_id' => $this->site->id, 'payload_hash' => hash('sha256', 'schema-only-physical-constraints')])->id;
    }

    protected function checkoutSchemaSale(string $kind = 'WHOLESALE', string $amount = '400000'): Sale
    {
        $shift = $this->schemaSession['shift'];

        return Sale::factory()->create(['site_id' => $this->site->id, 'shift_id' => $shift->id, 'business_period_id' => $shift->business_period_id,
            'sale_kind' => $kind, 'customer_id' => $kind === 'WHOLESALE' ? $this->customer->id : null, 'seller_id' => $this->actor->id,
            'total_qty' => '1', 'total_amount' => $amount]);
    }

    /** @param array<string,mixed> $values */
    protected function checkoutSchemaReceipt(array $values = []): string
    {
        $shift = $this->schemaSession['shift'];
        $saleId = array_key_exists('sale_id', $values) ? $values['sale_id'] : $this->checkoutSchemaSale()->id;

        return $this->row('payment_receipts', ['code' => 'PR-'.Str::uuid(), 'kind' => 'CHECKOUT', 'method' => 'CASH',
            'site_id' => $this->site->id, 'shift_id' => $shift->id, 'business_period_id' => $shift->business_period_id, 'cash_session_id' => $this->schemaSession['id'],
            'sale_kind_context' => 'WHOLESALE', 'sale_id' => $saleId, 'customer_id' => $this->customer->id, 'account_id' => $this->schemaAccount,
            'amount_tendered' => '400000', 'change_amount' => '0', 'retained_amount' => '400000', 'debt_before' => '1000000', 'debt_after' => '1000000',
            'account_version_before' => 2, 'account_version_after' => 2, 'received_at' => $this->stamp, 'posted_by' => $this->actor->id, 'posted_at' => $this->stamp,
            'request_result_id' => $this->checkoutSchemaRequest(), ...$values]);
    }

    protected function checkoutSchemaComponent(string $receipt, string $kind = 'CURRENT_SALE', string $amount = '400000'): string
    {
        $header = DB::table('payment_receipts')->where('id', $receipt)->firstOrFail();

        return $this->row('receipt_components', ['receipt_id' => $receipt, 'receipt_kind' => $header->kind,
            'sale_kind_context' => $header->sale_kind_context, 'kind' => $kind, 'amount' => $amount]);
    }

    /** @param array<string,mixed> $values */
    protected function checkoutSchemaSnapshot(array $values = []): string
    {
        $shift = $this->schemaSession['shift'];
        $receipt = isset($values['receipt_id']) ? DB::table('payment_receipts')->where('id', $values['receipt_id'])->firstOrFail() : null;

        return $this->row('sale_settlement_snapshots', ['sale_id' => $receipt?->sale_id ?? $this->checkoutSchemaSale()->id,
            'site_id' => $this->site->id, 'shift_id' => $shift->id, 'business_period_id' => $shift->business_period_id, 'cash_session_id' => $this->schemaSession['id'],
            'sale_kind' => 'WHOLESALE', 'customer_id' => $this->customer->id, 'account_id' => $this->schemaAccount,
            'receipt_id' => null, 'total_at_checkout' => '400000', 'amount_tendered' => '0', 'change_amount' => '0', 'retained_amount' => '0',
            'paid_at_checkout' => '0', 'debt_added_at_checkout' => '400000', 'debt_collection_amount' => '0', 'debt_before' => '1000000', 'debt_after' => '1400000',
            'account_version_before' => 2, 'account_version_after' => 3, 'cash_session_version_before' => 1, 'cash_session_version_after' => 1,
            'preview_fingerprint' => hash('sha256', 'schema-settlement'), 'request_result_id' => $receipt?->request_result_id ?? $this->checkoutSchemaRequest(),
            'actor_id' => $this->actor->id, 'posted_at' => $this->stamp, ...$values]);
    }

    /** @param array<string,mixed> $values */
    protected function checkoutSchemaCashEvent(string $receipt, array $values = []): string
    {
        $shift = $this->schemaSession['shift'];

        return $this->row('cash_events', ['cash_session_id' => $this->schemaSession['id'], 'site_id' => $this->site->id, 'shift_id' => $shift->id,
            'business_period_id' => $shift->business_period_id, 'sequence' => 2, 'event_type' => 'CUSTOMER_RECEIPT', 'signed_amount' => '400000',
            'source_type' => 'PAYMENT_RECEIPT', 'source_id' => $receipt, 'payment_receipt_id' => $receipt, 'cash_source_use_id' => null,
            'actor_id' => $this->actor->id, 'event_at' => $this->stamp, 'posted_at' => $this->stamp, ...$values]);
    }

    /** @param array<string,mixed> $values */
    protected function checkoutSchemaCreditEntry(string $snapshot, array $values = []): string
    {
        $shift = $this->schemaSession['shift'];

        return $this->row('receivable_entries', ['account_id' => $this->schemaAccount, 'customer_id' => $this->customer->id, 'site_id' => $this->site->id,
            'sequence' => 2, 'entry_type' => 'SALE_CREDIT', 'signed_amount' => '400000', 'balance_before' => '1000000', 'balance_after' => '1400000',
            'source_type' => 'SALE_SETTLEMENT_SNAPSHOT', 'source_id' => $snapshot, 'source_leg' => 'SALE_CREDIT', 'sale_settlement_snapshot_id' => $snapshot,
            'actor_id' => $this->actor->id, 'shift_id' => $shift->id, 'business_period_id' => $shift->business_period_id, 'posted_at' => $this->stamp, ...$values]);
    }

    /** @param array<string,mixed> $values */
    protected function checkoutSchemaDebtEntry(string $receipt, array $values = []): string
    {
        $shift = $this->schemaSession['shift'];

        return $this->row('receivable_entries', ['account_id' => $this->schemaAccount, 'customer_id' => $this->customer->id, 'site_id' => $this->site->id,
            'sequence' => 2, 'entry_type' => 'DEBT_COLLECTION', 'signed_amount' => '-400000', 'balance_before' => '1000000', 'balance_after' => '600000',
            'source_type' => 'PAYMENT_RECEIPT', 'source_id' => $receipt, 'source_leg' => 'DEBT_COLLECTION', 'payment_receipt_id' => $receipt,
            'actor_id' => $this->actor->id, 'shift_id' => $shift->id, 'business_period_id' => $shift->business_period_id, 'posted_at' => $this->stamp, ...$values]);
    }
}
