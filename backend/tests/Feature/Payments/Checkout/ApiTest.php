<?php

declare(strict_types=1);

namespace Tests\Feature\Payments\Checkout;

use App\Models\CashEvent;
use App\Models\Customer;
use App\Models\CustomerSiteAccount;
use App\Models\PaymentReceipt;
use App\Models\Permission;
use App\Models\ReceiptComponent;
use App\Models\ReceivableEntry;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\SaleSettlementSnapshot;
use App\Models\Site;
use App\Models\StockBalance;
use App\Modules\Identity\Access;
use PHPUnit\Framework\Attributes\DataProvider;

final class ApiTest extends CheckoutApiTestCase
{
    #[DataProvider('invalidCollectionSources')]
    public function test_cn57_collection_rejects_missing_customer_or_client_sale_link_without_any_write(string $invalid): void
    {
        $this->prepareCashCheckout();
        $sale = $this->apiCheckout('400000', 'cn57-existing-sale');
        $input = $this->collectionInput();
        $token = $this->postJson('/api/v1/debt-collections/preview', $input)->assertOk()->json('data.preview_token');
        if ($invalid === 'missing customer') {
            unset($input['customer_id']);
            $field = 'customer_id';
        } else {
            $input['sale_id'] = $sale['document_id'];
            $field = 'input';
        }
        $before = $this->rowHashes(allowHttpUsage: true);
        $this->postJson('/api/v1/debt-collections/preview', $input)->assertUnprocessable()
            ->assertJsonValidationErrors($field, 'details.errors');
        $this->assertSame($before, $this->rowHashes(allowHttpUsage: true));
        $this->postJson('/api/v1/debt-collections', [...$input, 'preview_token' => $token], ['Idempotency-Key' => 'cn57-invalid-collection'])
            ->assertUnprocessable()->assertJsonValidationErrors($field, 'details.errors');
        $this->assertSame($before, $this->rowHashes(allowHttpUsage: true));
    }

    /** @return array<string,array{string}> */
    public static function invalidCollectionSources(): array
    {
        return ['missing customer' => ['missing customer'], 'sale-linked collection' => ['sale-linked collection']];
    }

    #[DataProvider('invalidCheckoutSources')]
    public function test_cn57_checkout_rejects_missing_customer_or_client_receipt_sources_without_any_write(string $invalid): void
    {
        $this->prepareCashCheckout();
        $sale = $this->apiCheckout('400000', 'cn57-original-checkout');
        $input = $this->checkoutInput('400000', $invalid === 'retail debt component' ? 'RETAIL' : 'WHOLESALE');
        $token = $this->postJson('/api/v1/sales/preview', $input)->assertOk()->json('data.preview_token');
        if ($invalid === 'missing customer') {
            unset($input['customer_id']);
            $field = 'customer_id';
        } elseif ($invalid === 'checkout for another sale') {
            // A real same-site sale must not let the client bind the next checkout to its receipt.
            $input['receipt'] = ['kind' => 'CHECKOUT', 'sale_id' => $sale['document_id'], 'customer_id' => $this->customer->id];
            $field = 'receipt';
        } else {
            $input['receipt_components'] = [['kind' => 'DEBT_COLLECTION', 'amount' => '300000']];
            $field = 'receipt_components';
        }
        $before = $this->rowHashes(allowHttpUsage: true);
        $this->postJson('/api/v1/sales/preview', $input)->assertUnprocessable()
            ->assertJsonValidationErrors($field, 'details.errors');
        $this->assertSame($before, $this->rowHashes(allowHttpUsage: true));
        $this->postJson('/api/v1/sales', [...$input, 'preview_token' => $token], ['Idempotency-Key' => 'cn57-invalid-checkout'])
            ->assertUnprocessable()->assertJsonValidationErrors($field, 'details.errors');
        $this->assertSame($before, $this->rowHashes(allowHttpUsage: true));
    }

    /** @return array<string,array{string}> */
    public static function invalidCheckoutSources(): array
    {
        return ['missing wholesale customer' => ['missing customer'], 'wrong same-site sale' => ['checkout for another sale'],
            'retail debt component' => ['retail debt component']];
    }

    public function test_cn57_uninitialized_wholesale_account_returns_http_409_without_sale_stock_or_money_writes(): void
    {
        $this->prepareCashCheckout();
        $input = $this->checkoutInput('400000');
        $token = $this->postJson('/api/v1/sales/preview', $input)->assertOk()->json('data.preview_token');
        $unknown = Customer::factory()->create(['type' => 'WHOLESALE']);
        $this->assertDatabaseMissing('customer_site_accounts', ['customer_id' => $unknown->id, 'site_id' => $this->site->id]);
        $input['customer_id'] = $unknown->id;
        $before = $this->rowHashes(allowHttpUsage: true);
        $this->postJson('/api/v1/sales/preview', $input)->assertConflict()->assertJsonPath('code', 'ACCOUNT_NOT_INITIALIZED');
        $this->assertSame($before, $this->rowHashes(allowHttpUsage: true));
        $this->postJson('/api/v1/sales', [...$input, 'preview_token' => $token], ['Idempotency-Key' => 'cn57-account-not-ready'])
            ->assertConflict()->assertJsonPath('code', 'ACCOUNT_NOT_INITIALIZED');
        $this->assertSame($before, $this->rowHashes(allowHttpUsage: true));
    }

    public function test_existing_sales_api_posts_partial_payment_with_the_original_two_lot_fifo(): void
    {
        $this->prepareCashCheckout();
        $before = $this->rowHashes(allowHttpUsage: true);
        $input = $this->checkoutInput();
        $preview = $this->postJson('/api/v1/sales/preview', $input)->assertOk()->assertJsonPath('data.total_amount', '400000')
            ->assertJsonPath('data.total_qty', '10.000')->assertJsonPath('data.groups.0.items.0.qty', '8.000')
            ->assertJsonPath('data.groups.0.items.1.qty', '2.000')->assertJsonPath('data.settlement.paid_at_checkout', '250000')
            ->assertJsonPath('data.settlement.debt_added_at_checkout', '150000')->assertJsonPath('data.settlement.debt_after', '1150000');
        $this->assertSame($before, $this->rowHashes(allowHttpUsage: true));
        $result = $this->postJson('/api/v1/sales', [...$input, 'preview_token' => $preview->json('data.preview_token')],
            ['Idempotency-Key' => 'checkout-partial'])->assertOk()->assertJsonPath('operation', 'sales.post')
            ->assertJsonPath('payment_status_at_checkout', 'PARTIALLY_PAID')->assertJsonPath('payment_status', 'PARTIALLY_PAID')
            ->assertJsonPath('paid_at_checkout', '250000')->assertJsonPath('debt_added_at_checkout', '150000')->json();
        $this->assertDatabaseCount('sales', 1);
        $this->assertDatabaseCount('sale_items', 2);
        $this->assertDatabaseCount('payment_receipts', 1);
        $this->assertDatabaseCount('sale_settlement_snapshots', 1);
        $this->assertSame('28.000', StockBalance::query()->whereHas('location', fn ($query) => $query->where('site_id', $this->site->id))->sum('qty'));
        $receipt = PaymentReceipt::query()->sole();
        $this->assertSame($result['document_id'], $receipt->sale_id);
        $this->assertSame('250000', $receipt->retained_amount);
        $this->assertSame([['kind' => 'CURRENT_SALE', 'amount' => '250000']], ReceiptComponent::query()->get(['kind', 'amount'])->toArray());
        $this->assertSame('1150000', CustomerSiteAccount::query()->where('customer_id', $this->customer->id)->sole()->balance);
        $this->assertSame('150000', ReceivableEntry::query()->where('entry_type', 'SALE_CREDIT')->sole()->signed_amount);
        $this->assertNoCashAggregate($result);
    }

    public function test_zero_payment_still_posts_a_known_unpaid_snapshot_and_credit_without_a_zero_receipt_or_cash_event(): void
    {
        $this->prepareCashCheckout();
        $cashBefore = CashEvent::count();
        $result = $this->apiCheckout('0', 'checkout-unpaid');
        $this->assertSame('UNPAID', $result['payment_status_at_checkout']);
        $this->assertSame('0', $result['paid_at_checkout']);
        $this->assertSame('400000', $result['debt_added_at_checkout']);
        $this->assertNull($result['receipt_id']);
        $this->assertNull($result['cash_event_id']);
        $this->assertDatabaseCount('sale_settlement_snapshots', 1);
        $this->assertDatabaseCount('payment_receipts', 0);
        $this->assertDatabaseCount('receipt_components', 0);
        $this->assertSame($cashBefore, CashEvent::count());
        $this->assertSame('1400000', CustomerSiteAccount::query()->where('customer_id', $this->customer->id)->sole()->balance);
        $this->assertSame('400000', ReceivableEntry::query()->where('entry_type', 'SALE_CREDIT')->sole()->signed_amount);
        $this->assertSame('28.000', StockBalance::query()->whereHas('location', fn ($query) => $query->where('site_id', $this->site->id))->sum('qty'));
    }

    public function test_standalone_partial_collection_changes_no_sale_revenue_quantity_stock_or_checkout_snapshot(): void
    {
        $this->prepareCashCheckout();
        $before = $this->revenueAndStockRows();
        $result = $this->apiCollection();
        $this->assertSame($before, $this->revenueAndStockRows());
        $this->assertSame('payments.debt-collections.post', $result['operation']);
        $this->assertSame('PAYMENT_RECEIPT', $result['type']);
        $this->assertSame('DEBT_COLLECTION', $result['receipt_kind']);
        $this->assertSame('500000', $result['retained_amount']);
        $this->assertSame('500000', $result['debt_after']);
        $this->assertNull($result['snapshot_id']);
        $this->assertNull($result['total_sale']);
        $this->assertDatabaseCount('sales', 0);
        $this->assertDatabaseCount('sale_items', 0);
        $this->assertSame('500000', $this->checkoutCash->fresh()->posted_balance);
        $this->assertSame('-500000', ReceivableEntry::query()->where('entry_type', 'DEBT_COLLECTION')->sole()->signed_amount);
        $this->assertSame('CUSTOMER_RECEIPT', CashEvent::query()->where('payment_receipt_id', $result['receipt_id'])->sole()->event_type);
        $this->assertNull(PaymentReceipt::query()->sole()->sale_id);
        $this->assertNoCashAggregate($result);
    }

    public function test_original_partial_checkout_paid_credit_and_status_stay_frozen_after_aggregate_debt_is_fully_collected(): void
    {
        $this->prepareCashCheckout();
        $sale = $this->apiCheckout();
        $snapshot = SaleSettlementSnapshot::query()->sole()->getRawOriginal();
        $this->apiCollection('1150000', 'collect-all-later');
        $this->assertSame('0', CustomerSiteAccount::query()->where('customer_id', $this->customer->id)->sole()->balance);
        $this->assertSame($snapshot, SaleSettlementSnapshot::query()->sole()->getRawOriginal());
        $this->getJson('/api/v1/payment-receipts/'.$sale['receipt_id'])->assertOk()
            ->assertJsonPath('data.paid_at_checkout', '250000')->assertJsonPath('data.debt_added_at_checkout', '150000')
            ->assertJsonPath('data.payment_status_at_checkout', 'PARTIALLY_PAID')->assertJsonPath('data.payment_status', 'PARTIALLY_PAID')
            ->assertJsonPath('data.debt_before', '1000000')->assertJsonPath('data.debt_after', '1150000');
        $this->assertDatabaseCount('sales', 1);
        $this->assertSame(2, SaleItem::count());
    }

    public function test_standalone_collection_reuses_header_or_body_key_and_rejects_changed_payload_without_collecting_twice(): void
    {
        $this->prepareCashCheckout();
        $input = $this->collectionInput();
        $preview = $this->postJson('/api/v1/debt-collections/preview', $input)->assertOk()->json('data');
        $posted = [...$input, 'preview_token' => $preview['preview_token']];
        $first = $this->postJson('/api/v1/debt-collections', $posted, ['Idempotency-Key' => 'collection-once'])->assertOk()->json();
        $before = $this->rowHashes(allowHttpUsage: true);
        $this->postJson('/api/v1/debt-collections', [...$posted, 'request_key' => 'collection-once'])->assertOk()->assertExactJson($first);
        $this->postJson('/api/v1/debt-collections', [...$posted, 'amount_tendered' => '500001'], ['Idempotency-Key' => 'collection-once'])
            ->assertConflict()->assertJsonPath('code', 'REQUEST_KEY_CONFLICT');
        $this->postJson('/api/v1/debt-collections', [...$posted, 'request_key' => 'other-body-key'], ['Idempotency-Key' => 'collection-once'])
            ->assertUnprocessable()->assertJsonValidationErrors('request_key', 'details.errors');
        $this->assertSame($before, $this->rowHashes(allowHttpUsage: true));
        $this->assertDatabaseCount('payment_receipts', 1);
        $this->assertSame('500000', CustomerSiteAccount::query()->where('customer_id', $this->customer->id)->sole()->balance);
    }

    public function test_inactive_wholesale_customer_can_pay_old_debt_but_cannot_preview_a_new_sale(): void
    {
        $this->prepareCashCheckout();
        $this->customer->update(['is_active' => false]);
        $collected = $this->apiCollection('100000', 'collect-inactive-customer');
        $this->assertSame('900000', $collected['debt_after']);
        $this->assertSame('100000', $collected['debt_collection_amount']);
        $before = $this->rowHashes(allowHttpUsage: true);
        $this->postJson('/api/v1/sales/preview', $this->checkoutInput('400000'))->assertUnprocessable()
            ->assertJsonValidationErrors('customer_id', 'details.errors');
        $this->assertSame($before, $this->rowHashes(allowHttpUsage: true));
        $this->assertDatabaseCount('sales', 0);
        $this->assertDatabaseCount('sale_settlement_snapshots', 0);
        $this->assertDatabaseCount('payment_receipts', 1);
    }

    public function test_staff_without_cash_view_can_checkout_and_collect_but_never_receives_cash_aggregates(): void
    {
        $this->prepareCashCheckout();
        $staff = $this->paymentActor(['payments.view', 'payments.receive', 'sales.view', 'sales.create', 'customers.view']);
        $this->assertFalse(app(Access::class)->allows($staff, 'cash.view', $this->site->id));
        $this->authenticateApiDevice($staff);
        $sale = $this->apiCheckout();
        $collection = $this->apiCollection('100000', 'staff-collect');
        $this->assertNoCashAggregate($sale);
        $this->assertNoCashAggregate($collection);
        $this->assertNoCashAggregate($this->getJson('/api/v1/payment-receipts/'.$sale['receipt_id'])->assertOk()->json());
        $this->getJson('/api/v1/cash-sessions/'.$this->checkoutCash->id)->assertForbidden();
        $this->assertSame('1050000', CustomerSiteAccount::query()->where('customer_id', $this->customer->id)->sole()->balance);
    }

    public function test_revoking_payment_read_blocks_get_preview_replay_and_lookup_even_when_write_remains(): void
    {
        $this->prepareCashCheckout();
        $staff = $this->paymentActor(['payments.view', 'payments.receive', 'sales.view', 'sales.create', 'customers.view']);
        $this->authenticateApiDevice($staff);
        $input = $this->checkoutInput();
        $preview = $this->postJson('/api/v1/sales/preview', $input)->assertOk()->json('data');
        $posted = [...$input, 'preview_token' => $preview['preview_token']];
        $sale = $this->postJson('/api/v1/sales', $posted, ['Idempotency-Key' => 'read-revoked-sale'])->assertOk()->json();
        $collectionInput = $this->collectionInput('100000');
        $collectionPreview = $this->postJson('/api/v1/debt-collections/preview', $collectionInput)->assertOk()->json('data');
        $collectionPost = [...$collectionInput, 'preview_token' => $collectionPreview['preview_token']];
        $collection = $this->postJson('/api/v1/debt-collections', $collectionPost, ['Idempotency-Key' => 'read-revoked-collection'])->assertOk()->json();
        $staff->roles()->sole()->permissions()->detach(Permission::query()->where('code', 'payments.view')->sole());
        $this->assertTrue(app(Access::class)->allows($staff, 'payments.receive', $this->site->id));
        $this->assertTrue(app(Access::class)->allows($staff, 'sales.create', $this->site->id));
        $before = $this->rowHashes(allowHttpUsage: true);
        $this->getJson('/api/v1/payment-receipts/'.$sale['receipt_id'])->assertForbidden();
        $this->getJson('/api/v1/payment-receipts/'.$collection['receipt_id'])->assertForbidden();
        $this->getJson('/api/v1/payment-receipts?site_id='.$this->site->id)->assertForbidden();
        $this->postJson('/api/v1/sales/preview', $input)->assertForbidden();
        $this->postJson('/api/v1/sales', $posted, ['Idempotency-Key' => 'read-revoked-sale'])->assertForbidden();
        $this->postJson('/api/v1/debt-collections/preview', $this->collectionInput())->assertForbidden();
        $this->postJson('/api/v1/debt-collections', $collectionPost, ['Idempotency-Key' => 'read-revoked-collection'])->assertForbidden();
        $this->getJson('/api/v1/request-results?operation=sales.post&request_key=read-revoked-sale&site_id='.$this->site->id)->assertForbidden();
        $this->getJson('/api/v1/request-results?operation=payments.debt-collections.post&request_key=read-revoked-collection&site_id='.$this->site->id)->assertForbidden();
        $this->assertSame($before, $this->rowHashes(allowHttpUsage: true));
    }

    public function test_receipt_profile_and_source_sale_links_follow_separate_current_permissions(): void
    {
        $this->prepareCashCheckout();
        $sale = $this->apiCheckout();
        $reader = $this->paymentActor(['payments.view']);
        $this->authenticateApiDevice($reader);
        $url = '/api/v1/payment-receipts/'.$sale['receipt_id'];
        $response = $this->getJson($url)->assertOk()->assertJsonPath('data.retained_amount', '250000')
            ->assertJsonMissingPath('data.customer_id')->assertJsonMissingPath('data.customer')
            ->assertJsonMissingPath('data.sale_id')->assertJsonMissingPath('data.source_sale');
        $this->assertStringNotContainsString($this->customer->name, $response->getContent());
        $this->assertStringNotContainsString($this->customer->id, $response->getContent());
        $this->assertStringNotContainsString($sale['document_id'], $response->getContent());
        $role = $reader->roles()->sole();
        $role->permissions()->attach(Permission::query()->where('code', 'customers.view')->sole());
        $this->getJson($url)->assertOk()->assertJsonPath('data.customer.id', $this->customer->id)
            ->assertJsonPath('data.customer.name', $this->customer->name)->assertJsonMissingPath('data.source_sale');
        $role->permissions()->attach(Permission::query()->where('code', 'sales.view')->sole());
        $this->getJson($url)->assertOk()->assertJsonPath('data.source_sale.id', $sale['document_id'])
            ->assertJsonPath('data.source_sale.code', Sale::query()->findOrFail($sale['document_id'])->code);
        $role->permissions()->detach(Permission::query()->whereIn('code', ['customers.view', 'sales.view'])->pluck('id'));
        $this->getJson($url)->assertOk()->assertJsonMissingPath('data.customer')->assertJsonMissingPath('data.source_sale');
    }

    public function test_receipt_get_list_filters_and_scope_are_read_only_with_bounded_pagination(): void
    {
        $this->prepareCashCheckout();
        $sale = $this->apiCheckout();
        $this->apiCollection('100000');
        $other = Site::factory()->create();
        $before = $this->rowHashes(allowHttpUsage: true);
        $this->getJson('/api/v1/payment-receipts?site_id='.$this->site->id)->assertOk()
            ->assertJsonPath('meta.total', 2)->assertJsonPath('meta.per_page', 50);
        $this->getJson('/api/v1/payment-receipts?site_id='.$this->site->id.'&kind=DEBT_COLLECTION&per_page=1')->assertOk()
            ->assertJsonCount(1, 'data')->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.kind', 'DEBT_COLLECTION');
        $this->getJson('/api/v1/payment-receipts?site_id='.$this->site->id.'&per_page=1&page=2')->assertOk()
            ->assertJsonCount(1, 'data')->assertJsonPath('meta.total', 2)->assertJsonPath('meta.last_page', 2);
        $this->getJson('/api/v1/payment-receipts/'.$sale['receipt_id'])->assertOk();
        $this->getJson('/api/v1/payment-receipts?site_id='.$this->site->id.'&per_page=101')->assertUnprocessable();
        $this->getJson('/api/v1/payment-receipts?site_id='.$this->site->id.'&kind=REFUND')->assertUnprocessable();
        $this->getJson('/api/v1/payment-receipts?site_id='.$this->site->id.'&unknown=1')->assertUnprocessable();
        $this->getJson('/api/v1/payment-receipts?site_id='.$other->id)->assertForbidden();
        $this->assertSame($before, $this->rowHashes(allowHttpUsage: true));
    }

    #[DataProvider('noCollections')]
    public function test_no_collection_returns_no_token_and_post_without_token_records_no_zero_money(string $debt, string $tendered): void
    {
        $this->prepareCashCheckout($debt);
        $before = $this->rowHashes(allowHttpUsage: true);
        $input = $this->collectionInput($tendered);
        $this->postJson('/api/v1/debt-collections/preview', $input)->assertOk()->assertJsonPath('data.status', 'NO_COLLECTION')
            ->assertJsonPath('data.can_post', false)->assertJsonPath('data.preview_token', null)->assertJsonPath('data.expires_at', null);
        $this->postJson('/api/v1/debt-collections', $input, ['Idempotency-Key' => 'no-collection'])
            ->assertConflict()->assertJsonPath('code', 'NOTHING_TO_COLLECT');
        $this->assertDatabaseCount('payment_receipts', 0);
        $this->assertDatabaseCount('receipt_components', 0);
        $this->assertSame($before, $this->rowHashes(allowHttpUsage: true));
    }

    /** @return array<string,array{string,string}> */
    public static function noCollections(): array
    {
        return ['no payment' => ['1000000', '0'], 'no old debt' => ['0', '50000']];
    }
}
