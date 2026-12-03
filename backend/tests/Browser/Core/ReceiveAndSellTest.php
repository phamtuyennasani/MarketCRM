<?php

namespace Tests\Browser\Core;

use App\Models\Sale;
use Laravel\Dusk\Browser;
use PHPUnit\Framework\Attributes\Group;
use Tests\Browser\Support\SalesBrowserTestCase;

#[Group('crm-core')]
#[Group('crm-b06')]
class ReceiveAndSellTest extends SalesBrowserTestCase
{
    public function test_web04_native_sale_of_twelve_kg_uses_eight_and_four_and_read_back_total_is_180000(): void
    {
        // The independent 96+4 receipt fixture is exercised by ReceivingTest.
        // This product has only the A8/B30 opening lots, so its FIFO is unambiguous.
        $this->browse(function (Browser $browser): void {
            $this->openCart($browser);
            $this->fillAndPreview($browser);
            $state = $this->cartState($browser);
            $this->assertSame('180000', $state['preview']['total_amount']);
            $this->assertSame(['8.000', '4.000'], array_column($state['preview']['groups'][0]['items'], 'qty'));
            $browser->assertSeeIn('@sale-preview-panel', 'WEB-FIFO-A')->assertSeeIn('@sale-preview-panel', 'WEB-FIFO-B')
                ->assertSeeIn('@sale-preview-panel', '8.000')->assertSeeIn('@sale-preview-panel', '4.000')
                ->assertSeeIn('@sale-preview-total', '180.000 đ');
            $this->assertDatabaseCount('sales', 0);
            $this->assertRemaining('8.000', '30.000');
            $browser->click('@sale-confirm')->waitFor('@sale-show')->assertSeeIn('@sale-total', '180.000 đ')
                ->assertSee('8.000')->assertSee('4.000')->assertMissing('@sale-confirm')->screenshot('B06-sale-desktop')
                ->resize(768, 1024)->screenshot('B06-sale-tablet');
            $browser->assertScript('document.documentElement.scrollWidth <= window.innerWidth', true);
            $sale = Sale::query()->sole();
            $this->assertSame('12.000', $sale->total_qty);
            $this->assertSame('180000', $sale->total_amount);
            $this->assertSame(['8.000', '4.000'], $sale->items()->orderBy('line_no')->pluck('qty')->all());
            $this->assertSame('180000', $sale->items()->sum('line_amount'));
            $this->assertDatabaseCount('sale_groups', 1);
            $this->assertDatabaseCount('sale_items', 2);
            $this->assertRemaining('0.000', '26.000');
            $browser->visit('/crm/stock');
            $this->ready($browser, 'stock-index');
            $browser->assertSee('WEB-FIFO-B')->assertSee('26.000')->screenshot('B06-stock-after-sale-tablet');
            $this->artisan('crm:reconcile-inventory')->assertSuccessful();
        });
    }
}
