<?php

declare(strict_types=1);

namespace Tests\Feature\Core\Sales;

use App\Livewire\Sales\Create;
use Livewire\Livewire;

final class CheckoutFieldsTest extends SalesTestCase
{
    public function test_stock_only_sales_form_does_not_offer_tendered_cash(): void
    {
        $this->stock();
        $this->actingAs($this->actor)->withSession(['crm.site_id' => $this->site->id]);
        $form = Livewire::test(Create::class)->assertSet('operatingMode', 'STOCK_ONLY')
            ->assertDontSeeHtml('dusk="sale-cash-input"')->assertDontSeeHtml('dusk="sale-amount-tendered"');
        $this->assertArrayNotHasKey('amount_tendered', $form->get('form'));
    }
}
