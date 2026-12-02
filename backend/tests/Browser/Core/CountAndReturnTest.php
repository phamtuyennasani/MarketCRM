<?php

namespace Tests\Browser\Core;

use App\Models\InventoryAdjustment;
use App\Models\RequestResult;
use App\Models\Shift;
use App\Models\ShiftCloseSnapshot;
use App\Models\StockBalance;
use App\Models\StockConditionChange;
use App\Models\StockEvent;
use Laravel\Dusk\Browser;
use PHPUnit\Framework\Attributes\Group;
use Tests\Browser\Support\StockCountBrowserTestCase;

#[Group('crm-core')]
#[Group('crm-b07')]
class CountAndReturnTest extends StockCountBrowserTestCase
{
    // B07 covers the HOLD/count/cancel/close part of WEB06. Customer returns
    // after a closed shift belong to B08 and are not asserted by this file yet.
    public function test_partial_web06_native_hold_cancel_and_new_approved_count_close_from_27_to_26(): void
    {
        $this->browse(function (Browser $browser): void {
            $this->login($browser);
            $browser->visit('/crm/stock/condition-changes/create');
            $this->ready($browser, 'condition-change-form');
            $browser->assertSelected('@condition-direction', 'SELLABLE')
                ->type('textarea[wire\\:model="form.reason"]', 'Tạm giữ để kiểm tra chất lượng')
                ->assertInputValue('textarea[wire\\:model="form.reason"]', 'Tạm giữ để kiểm tra chất lượng')
                ->select('@stock-document-lot-0', $this->lot->id)->assertSelected('@stock-document-lot-0', $this->lot->id)
                ->keys('@stock-document-lot-0', '{escape}', '{tab}')
                ->type('@stock-document-qty-0', '3')->assertInputValue('@stock-document-qty-0', '3')
                ->waitForLivewire(fn (Browser $page) => $page->click('@stock-document-review'))->waitFor('@stock-document-confirmation');
            $this->ready($browser, 'stock-document-confirmation');
            $browser->click('@stock-document-confirm')->waitFor('@condition-change-show')->assertSee('Bán được → Tạm giữ');
            $this->assertSame('3.000', StockConditionChange::query()->sole()->total_qty);
            $this->assertBalanceTotal('27.000');
            $balances = StockBalance::query()->where('lot_id', $this->lot->id)
                ->whereHas('location', fn ($query) => $query->where('site_id', $this->site->id));
            $this->assertSame('24.000', (clone $balances)->where('condition', 'SELLABLE')->sole()->qty);
            $this->assertSame('3.000', (clone $balances)->where('condition', 'HOLD')->sole()->qty);

            $cancelled = $this->beginCount($browser);
            $this->assertSame('COUNTING', Shift::query()->findOrFail($this->shiftId)->status);
            $this->saveActual26($browser, $cancelled, '24.000');
            $manifest = $cancelled->source_manifest;
            $events = StockEvent::query()->count();
            $this->transition($browser, 'cancel', 'Đã hủy');
            $this->assertSame('OPEN', Shift::query()->findOrFail($this->shiftId)->status);
            $this->assertBalanceTotal('27.000');
            $this->assertDatabaseCount('inventory_adjustments', 0);
            $this->assertDatabaseCount('shift_close_snapshots', 0);
            $this->assertSame($events, StockEvent::query()->count());

            $count = $this->beginCount($browser);
            $this->assertNotSame($cancelled->id, $count->id);
            $this->assertSame('27.000', $count->cutoff_total_qty);
            $this->assertSame($manifest, $cancelled->fresh()->source_manifest);
            $this->assertSame('26.000', $cancelled->lines()->sum('actual_qty'));
            $this->saveActual26($browser, $count, '24.000');
            $browser->scrollTo('@count-save')->screenshot('B07-count-saved-desktop');
            $this->transition($browser, 'submit', 'Chờ duyệt');
            $browser->assertMissing('@count-save')->assertMissing('@count-actual-0');
            $this->assertBalanceTotal('27.000');
            $this->transition($browser, 'approve', 'Đã duyệt, chờ chốt');
            $this->assertBalanceTotal('27.000');
            $this->assertDatabaseCount('inventory_adjustments', 0);
            $browser->resize(768, 1024)->scrollTo('@count-status')->screenshot('B07-count-approved-tablet');
            $browser->waitForLivewire(fn (Browser $page) => $page->click('@count-prepare-close'))->waitFor('@count-action-confirmation');
            $this->ready($browser, 'count-action-confirmation');
            $browser->click('@count-confirm')->waitFor('@shift-close-report');
            $this->assertClosedOnce();
            $this->assertReport($browser);
            $browser->scrollTo('@close-cost-status')->screenshot('B07-close-missing-cost-tablet')
                ->resize(1280, 900)->scrollTo('@shift-close-report')->screenshot('B07-close-report-desktop');

            $browser->visit('/crm/stock-counts/'.$count->id)->waitFor('@stock-count-show')->assertSeeIn('@count-status', 'Đã chốt')
                ->assertMissing('@count-prepare-close')->assertMissing('@count-confirm')->assertMissing('@count-save');
            $browser->visit('/crm/shifts/'.$this->shiftId.'/close-report')->waitFor('@shift-close-report')->refresh()->waitFor('@shift-close-report');
            $this->assertClosedOnce();
            $this->assertReport($browser);
            $this->artisan('crm:reconcile-inventory')->assertSuccessful();
        });
    }

    public function test_partial_web06_close_response_loss_retries_same_key_after_real_commit_without_duplicate_posting(): void
    {
        $this->browse(function (Browser $browser): void {
            $this->login($browser);
            $count = $this->beginCount($browser);
            $this->saveActual26($browser, $count);
            $this->transition($browser, 'submit', 'Chờ duyệt');
            $this->transition($browser, 'approve', 'Đã duyệt, chờ chốt');
            $browser->waitForLivewire(fn (Browser $page) => $page->click('@count-prepare-close'))->waitFor('@count-action-confirmation');
            $this->ready($browser, 'count-action-confirmation');
            $before = $this->countState($browser);
            // Lose only the received close response, after the real server body
            // completed. No form value, component state or server result is faked.
            $browser->script(<<<'JS'
                const originalFetch = window.fetch.bind(window);
                window.__crmLostCloseResponse = null;
                window.fetch = async (input, options) => {
                    let request;
                    try { request = JSON.parse(options?.body ?? '{}'); } catch {}
                    const closing = request?.components?.some(component => component.calls?.some(call => call.method === 'confirm'));
                    if (!closing) return originalFetch(input, options);
                    window.fetch = originalFetch;
                    const response = await originalFetch(input, options);
                    const body = await response.clone().text();
                    window.__crmLostCloseResponse = {status: response.status, bodyReceived: body.length > 0};
                    throw new TypeError('Injected response loss after the real shift close completed.');
                };
                JS);
            $browser->click('@count-confirm')->waitUntil('window.__crmLostCloseResponse?.status === 200 && window.__crmLostCloseResponse.bodyReceived')
                ->waitFor('@count-retry')->assertVisible('@count-lookup')->assertMissing('@count-save')
                ->scrollTo('@count-retry')->screenshot('B07-close-pending-after-commit-desktop');
            $this->assertClosedOnce();
            $this->assertEquals($before, $this->countState($browser));
            $this->assertSame(1, RequestResult::query()->where('operation', 'shifts.close')->where('request_key', $before['requestKey'])->count());
            $browser->click('@count-retry')->waitFor('@shift-close-report');
            $this->assertClosedOnce();
            $this->assertReport($browser);
            $this->assertSame(1, RequestResult::query()->where('operation', 'shifts.close')->where('request_key', $before['requestKey'])->count());
            $browser->resize(768, 1024)->screenshot('B07-close-retry-same-key-tablet');
            $this->artisan('crm:reconcile-inventory')->assertSuccessful();
        });
    }

    private function assertClosedOnce(): void
    {
        $this->assertSame('CLOSED', Shift::query()->findOrFail($this->shiftId)->status);
        $this->assertBalanceTotal('26.000');
        $this->assertDatabaseCount('inventory_adjustments', 1);
        $this->assertDatabaseCount('shift_close_snapshots', 1);
        $this->assertSame('-1.000', InventoryAdjustment::query()->sole()->total_qty_delta);
        $this->assertSame(1, StockEvent::query()->where('type', 'COUNT_ADJUSTMENT')->count());
        $this->assertDatabaseCount('waste_documents', 0);
        $snapshot = ShiftCloseSnapshot::query()->sole();
        $this->assertSame('27.000', $snapshot->cutoff_total_qty);
        $this->assertSame('26.000', $snapshot->actual_total_qty);
        $this->assertSame('0.000', $snapshot->new_waste_total_qty);
        $this->assertSame('-1.000', $snapshot->adjustment_total_qty);
        $this->assertSame('PENDING', $snapshot->costLots()->sole()->cost_status);
        $this->assertSame($this->lot->id, $snapshot->costLots()->sole()->lot_id);
    }

    private function assertReport(Browser $browser): void
    {
        $browser->assertPathIs('/crm/shifts/'.$this->shiftId.'/close-report')
            ->assertSeeIn('@close-cutoff_total_qty', '27.000 kg')->assertSeeIn('@close-actual_total_qty', '26.000 kg')
            ->assertSeeIn('@close-recorded_waste_qty', '0.000 kg')->assertSeeIn('@close-new_waste_total_qty', '0.000 kg')
            ->assertSeeIn('@close-adjustment_total_qty', '-1.000 kg')
            ->assertSeeIn('@close-cost-status', 'Chưa có giá')->assertSeeIn('@close-cost-status', $this->lot->lot_code);
    }
}
