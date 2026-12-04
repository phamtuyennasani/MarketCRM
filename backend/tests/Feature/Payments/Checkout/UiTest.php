<?php

declare(strict_types=1);

namespace Tests\Feature\Payments\Checkout;

use App\Livewire\CashSessions\Show;
use App\Livewire\DebtCollections\Form as CollectionForm;
use App\Livewire\PaymentReceipts\Index as ReceiptIndex;
use App\Livewire\PaymentReceipts\Show as ReceiptShow;
use App\Livewire\Sales\Create as SaleForm;
use App\Models\PaymentReceipt;
use App\Models\SaleSettlementSnapshot;
use App\Support\Crm\OfficeChannel;
use Livewire\Livewire;

/** Component boundary/read assertions; API/domain money invariants remain in their existing suites. */
final class UiTest extends CheckoutApiTestCase
{
    public function test_crm_denies_checkout_and_debt_collection_without_any_business_write(): void
    {
        $this->prepareCashCheckout();
        $this->actingAs($this->actor, 'web');
        $before = $this->ledgerRows();
        foreach (['crm.sales.create', 'crm.debt-collections.create'] as $route) {
            $this->get(route($route))->assertForbidden()->assertSee(OfficeChannel::FIELD_APP_MESSAGE);
        }
        Livewire::test(SaleForm::class)->assertForbidden();
        Livewire::withQueryParams(['site_id' => $this->site->id])->test(CollectionForm::class)->assertForbidden();
        $this->assertSame($before, $this->ledgerRows());
    }

    public function test_office_reads_an_api_collection_receipt_and_cash_history_without_reposting_money(): void
    {
        $this->prepareCashCheckout();
        $result = $this->apiCollection();
        $receipt = PaymentReceipt::query()->findOrFail($result['document_id']);
        $this->assertNoCashAggregate($result);
        $this->actingAs($this->actor, 'web');
        $before = $this->ledgerRows();
        Livewire::test(ReceiptIndex::class)->assertSee($receipt->code)
            ->assertDontSeeHtml('href="'.route('crm.debt-collections.create').'"');
        Livewire::test(ReceiptShow::class, ['receipt' => $receipt->id])->assertSee('Thu nợ riêng')
            ->assertSee('Trả nợ cộng dồn tại điểm')->assertSee('500.000 đ');
        Livewire::test(Show::class, ['session' => $this->checkoutCash->id])->assertSee('Thu tiền khách');
        $this->assertSame($before, $this->ledgerRows());
        $this->assertDatabaseCount('payment_receipts', 1);
    }

    public function test_office_reads_the_immutable_api_checkout_settlement_and_cannot_create_another_sale(): void
    {
        $this->prepareCashCheckout();
        $result = $this->apiCheckout();
        $snapshot = SaleSettlementSnapshot::query()->where('sale_id', $result['document_id'])->sole();
        $this->assertSame(['250000', '150000'], [$snapshot->paid_at_checkout, $snapshot->debt_added_at_checkout]);
        $this->actingAs($this->actor, 'web');
        $before = $this->ledgerRows();
        $this->get(route('crm.sales.show', $result['document_id']))->assertOk()->assertSee('250.000 đ')
            ->assertDontSee('Khách trả hàng')->assertDontSee('Đảo toàn bộ đơn')->assertDontSee('Chỉnh giá đơn');
        Livewire::test(SaleForm::class)->assertForbidden();
        $this->assertSame($before, $this->ledgerRows());
        $this->assertDatabaseCount('sales', 1);
        $this->assertDatabaseCount('payment_receipts', 1);
    }

    /** @return array<string,array{count:int,sha256:string}> */
    private function ledgerRows(): array
    {
        return $this->rowHashes(['payment_receipts', 'receipt_components', 'sale_settlement_snapshots', 'receivable_entries',
            'customer_site_accounts', 'cash_events', 'cash_sessions', 'sales', 'sale_groups', 'sale_items',
            'stock_events', 'stock_movements', 'stock_balances', 'request_results', 'audit_logs']);
    }
}
