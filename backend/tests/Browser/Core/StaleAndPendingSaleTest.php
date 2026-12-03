<?php

namespace Tests\Browser\Core;

use App\Models\RequestResult;
use App\Models\Sale;
use App\Models\Shift;
use App\Support\Clock\Clock;
use Laravel\Dusk\Browser;
use PHPUnit\Framework\Attributes\Group;
use Tests\Browser\Support\SalesBrowserTestCase;

#[Group('crm-core')]
#[Group('crm-b06')]
class StaleAndPendingSaleTest extends SalesBrowserTestCase
{
    public function test_web05_two_browser_sessions_require_an_explicit_new_preview_after_stock_changed(): void
    {
        $competitor = $this->salesActor('Người bán cạnh tranh');
        $this->browse(function (Browser $first, Browser $second) use ($competitor): void {
            $this->openCart($first);
            $this->fillAndPreview($first);
            $oldKey = $this->cartState($first)['requestKey'];
            $this->openCart($second, $competitor);
            $this->fillAndPreview($second, '1');
            $second->click('@sale-confirm')->waitFor('@sale-show');
            $this->assertDatabaseCount('sales', 1);
            $this->activateBrowser($first);
            $first->waitForLivewire(fn (Browser $page) => $page->click('@sale-confirm'))
                ->assertSee('Tồn hoặc phân bổ FIFO đã thay đổi')->assertSee('Xem lại phân bổ mới')
                ->assertMissing('@sale-confirm')->assertInputValue('@sale-qty-0', '12')->assertEnabled('@sale-qty-0')
                ->screenshot('B06-stale-preview-desktop');
            $stale = $this->cartState($first);
            $this->assertSame($oldKey, $stale['requestKey']);
            $this->assertFalse($stale['pending']);
            $this->assertTrue($stale['needsReview']);
            $this->assertDatabaseCount('sales', 1);
            $this->assertRemaining('7.000', '30.000');
            $first->waitForLivewire(fn (Browser $page) => $page->press('@sale-preview'))->waitFor('@sale-confirm');
            $current = $this->cartState($first);
            $this->assertNotSame($oldKey, $current['requestKey']);
            $this->assertSame(['7.000', '5.000'], array_column($current['preview']['groups'][0]['items'], 'qty'));
            $this->assertDatabaseCount('sales', 1);
            $first->click('@sale-confirm')->waitFor('@sale-show')->assertSeeIn('@sale-total', '180.000 đ')
                ->assertSee('7.000')->assertSee('5.000');
            $this->assertDatabaseCount('sales', 2);
            $this->assertRemaining('0.000', '25.000');
        });
    }

    public function test_web05_lost_response_after_real_commit_keeps_cart_and_retries_same_key_after_shift_closed(): void
    {
        $this->browse(function (Browser $browser): void {
            $this->openCart($browser);
            $this->fillAndPreview($browser);
            $before = $this->cartState($browser);
            // Drop only the received postSale response, after the real HTTP body
            // has completed. No server endpoint, component state, or form value is faked.
            $browser->script(<<<'JS'
                const originalFetch = window.fetch.bind(window);
                window.__crmLostSaleResponse = null;
                window.fetch = async (input, options) => {
                    let request;
                    try { request = JSON.parse(options?.body ?? '{}'); } catch {}
                    const posting = request?.components?.some(component => component.calls?.some(call => call.method === 'postSale'));
                    if (!posting) return originalFetch(input, options);
                    window.fetch = originalFetch;
                    const response = await originalFetch(input, options);
                    const body = await response.clone().text();
                    window.__crmLostSaleResponse = {status: response.status, bodyReceived: body.length > 0};
                    throw new TypeError('Injected response loss after the real sale request completed.');
                };
                JS);
            $browser->click('@sale-confirm')->waitUntil('window.__crmLostSaleResponse?.status === 200 && window.__crmLostSaleResponse.bodyReceived')
                ->assertSee('Đang xác định kết quả bán')->assertDisabled('@sale-qty-0')->assertDisabled('@sale-preview')
                ->assertInputValue('@sale-qty-0', '12')->assertInputValue('@sale-price-0', '15.000')
                ->scrollTo('@sale-lookup')
                ->screenshot('B06-pending-after-commit-desktop');
            $after = $this->cartState($browser);
            $this->assertSame($before['requestKey'], $after['requestKey']);
            $this->assertEquals($before['confirmedInput'], $after['confirmedInput']);
            $sale = Sale::query()->sole();
            $this->assertSame('12.000', $sale->total_qty);
            $this->assertRemaining('0.000', '26.000');
            // B07 owns the close workflow. Here only its completed state is a
            // fixture to verify that a committed B06 retry bypasses new-sale checks.
            Shift::query()->whereKey($this->shiftId)->update(['status' => 'CLOSED', 'version' => 2, 'closed_by' => $this->actor->id,
                'closed_at' => app(Clock::class)->now()->format('Y-m-d H:i:s.u')]);
            $browser->click('@sale-retry')->waitFor('@sale-show')->assertPathIs('/crm/sales/'.$sale->id)
                ->assertSeeIn('@sale-total', '180.000 đ')->resize(768, 1024)->screenshot('B06-retry-committed-sale-tablet');
            $this->assertDatabaseCount('sales', 1);
            $this->assertDatabaseCount('sale_items', 2);
            $this->assertSame(1, RequestResult::query()->where('operation', 'sales.post')->where('request_key', $before['requestKey'])->count());
            $this->assertRemaining('0.000', '26.000');
        });
    }
}
