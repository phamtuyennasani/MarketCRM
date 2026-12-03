<?php

declare(strict_types=1);

namespace Tests\Feature\Payments\Checkout;

use App\Models\CashEvent;
use App\Models\CustomerSiteAccount;
use App\Models\PaymentReceipt;
use App\Models\ReceivableEntry;
use App\Modules\Cash\Queries\CashReconciliation;
use App\Modules\Catalog\CatalogKind;
use App\Modules\Catalog\SaveCatalogEntry;
use App\Modules\Receivables\Queries\ReconcileReceivablesQuery;

final class ArchivedCollectionPolicyTest extends CheckoutApiTestCase
{
    public function test_inactive_wholesale_customer_can_repay_ready_debt_but_cannot_create_a_sale(): void
    {
        // Confirmed policy: inactive wholesale may repay READY debt; no customer type flip is exercised.
        $this->prepareCashCheckout();
        $saleInput = $this->checkoutInput('400000');
        $salePreview = $this->postJson('/api/v1/sales/preview', $saleInput)->assertOk()->json('data');
        app(SaveCatalogEntry::class)->handle($this->actor, CatalogKind::Customers,
            ['code' => $this->customer->code, 'name' => $this->customer->name, 'phone' => $this->customer->phone,
                'address' => $this->customer->address, 'notes' => $this->customer->notes, 'type' => 'WHOLESALE',
                'is_active' => false, 'version' => $this->customer->version],
            'archive-repay-customer', $this->customer->id, $this->site->id);
        $this->customer->refresh();
        $this->assertFalse($this->customer->is_active);
        $this->assertSame('WHOLESALE', $this->customer->type);
        $beforeDenied = $this->rowHashes(allowHttpUsage: true);
        $this->postJson('/api/v1/sales/preview', $saleInput)->assertUnprocessable()->assertJsonValidationErrors('customer_id');
        $this->postJson('/api/v1/sales', [...$saleInput, 'preview_token' => $salePreview['preview_token']],
            ['Idempotency-Key' => 'archived-sale-refused'])->assertUnprocessable()->assertJsonValidationErrors('customer_id');
        $this->assertSame($beforeDenied, $this->rowHashes(allowHttpUsage: true));

        $stock = $this->revenueAndStockRows();
        $this->apiCollection('500000', 'archived-customer-collect');
        $receipt = PaymentReceipt::query()->where('customer_id', $this->customer->id)->where('kind', 'DEBT_COLLECTION')->sole();
        $account = CustomerSiteAccount::query()->where('customer_id', $this->customer->id)->where('site_id', $this->site->id)->sole();
        $this->assertSame('POSTED', $receipt->status);
        $this->assertNull($receipt->sale_id);
        $this->assertSame('500000', $receipt->retained_amount);
        $this->assertSame('READY', $account->initialization_status);
        $this->assertSame('500000', $account->balance);
        $this->assertSame(1, CashEvent::query()->where('payment_receipt_id', $receipt->id)->count());
        $this->assertSame(1, ReceivableEntry::query()->where('payment_receipt_id', $receipt->id)->where('source_leg', 'DEBT_COLLECTION')->count());
        $this->assertSame($stock, $this->revenueAndStockRows());
        $this->assertTrue(app(CashReconciliation::class)->reconcile()['ok']);
        $this->assertSame([], app(ReconcileReceivablesQuery::class)->read());
    }
}
