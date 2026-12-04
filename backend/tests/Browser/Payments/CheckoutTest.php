<?php

namespace Tests\Browser\Payments;

use App\Models\PaymentReceipt;
use App\Modules\Sales\Actions\PostSale;
use App\Modules\Sales\Actions\PreviewSale;
use Laravel\Dusk\Browser;
use PHPUnit\Framework\Attributes\Group;
use Tests\Browser\Support\SettlementCorrectionsBrowserTestCase;

#[Group('crm-payments')]
#[Group('crm-b14')]
class CheckoutTest extends SettlementCorrectionsBrowserTestCase
{
    public function test_office_reads_checkout_snapshot_and_collection_without_sale_or_collection_controls(): void
    {
        $input = ['site_id' => $this->site->id, 'expected_shift_id' => $this->shiftId,
            'sale_kind' => 'WHOLESALE', 'customer_id' => $this->wrongCustomer->id, 'amount_tendered' => '250000',
            'groups' => [['product_id' => $this->product->id, 'total_qty' => '10', 'unit_price' => '40000']]];
        $input['preview_token'] = app(PreviewSale::class)->handle($this->actor, $input)['preview_token'];
        $result = app(PostSale::class)->handle($this->actor, 'office-cash-checkout-fixture', $input);
        $receipts = PaymentReceipt::count();
        $this->browse(function (Browser $browser) use ($result): void {
            $browser->resize(1440, 900)->visit('/login');
            $this->ready($browser, 'login-button');
            $browser->type('username', $this->actor->username)->type('password', 'password')->click('@login-button')
                ->waitForLocation('/crm/dashboard');
            $browser->visit('/crm/sales/'.$result['document_id'])->waitFor('@sale-show')
                ->assertSeeIn('@sale-checkout-payment', 'Đã trả một phần lúc mua')
                ->assertSeeIn('@sale-checkout-payment', '250.000 đ')->assertSeeIn('@sale-checkout-payment', '150.000 đ')
                ->assertMissing('@sale-confirm')->assertMissing('@sale-return');
            $browser->visit('/crm/payment-receipts/'.$this->receipt->id)->waitFor('@payment-receipt-show')
                ->assertSee($this->receipt->code)->assertSee('300.000 đ')->assertSee($this->wrongCustomer->name)
                ->assertMissing('@debt-review')->assertMissing('@financial-command-confirm');
            $browser->visit('/crm/payment-receipts')->waitFor('@payment-receipts-index')
                ->assertMissing('a[href="'.route('crm.debt-collections.create').'"]');
            foreach ([route('crm.sales.create'), route('crm.debt-collections.create')] as $url) {
                $browser->visit($url)->waitFor('[data-error-page="403"]')
                    ->assertSee('Thực hiện thao tác này trên ứng dụng Flutter.');
            }
        });
        $this->assertSame($receipts, PaymentReceipt::count());
        $this->assertDatabaseCount('sales', 1);
        $this->assertRemaining('0.000', '28.000');
    }
}
