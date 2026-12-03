<?php

namespace Tests\Browser\Core;

use App\Models\Lot;
use App\Models\Reason;
use App\Models\RequestResult;
use App\Models\Sale;
use App\Models\SaleReturn;
use App\Models\Shift;
use App\Models\ShiftCloseSnapshot;
use App\Models\StockBalance;
use App\Models\StockCount;
use App\Models\StockEvent;
use App\Models\WasteDocument;
use App\Modules\Inventory\Actions\ApproveStockCount;
use App\Modules\Inventory\Actions\BeginStockCount;
use App\Modules\Inventory\Actions\SaveStockCount;
use App\Modules\Inventory\Actions\SubmitStockCount;
use App\Modules\Sales\Actions\PostSale;
use App\Modules\Sales\Actions\PreviewSale;
use App\Modules\Shifts\Actions\ActivateBusinessPeriod;
use App\Modules\Shifts\Actions\CloseShift;
use App\Modules\Shifts\Actions\CreateBusinessPeriod;
use App\Modules\Shifts\Actions\OpenShift;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Artisan;
use Laravel\Dusk\Browser;
use PHPUnit\Framework\Attributes\Group;
use Tests\Browser\Support\SalesBrowserTestCase;

#[Group('crm-core')]
#[Group('crm-b08')]
class SaleReturnsTest extends SalesBrowserTestCase
{
    public function test_web06_native_mixed_return_of_closed_shift_sale_preserves_original_snapshot_and_fifo(): void
    {
        [$sale, $snapshot] = $this->soldClosedAndNextShift();
        $beforeSale = $sale->getAttributes();
        $beforeSnapshot = $snapshot->getAttributes();
        $lots = Lot::query()->orderBy('id')->get()->map->getAttributes()->all();
        $item = $sale->items()->orderBy('line_no')->firstOrFail();

        $this->browse(function (Browser $browser) use ($sale, $snapshot, $item): void {
            $this->openReturn($browser, $sale);
            $this->selectReturnItem($browser, 0, $item->id);
            $browser->type('@return-qty-0', '1')->assertInputValue('@return-qty-0', '1')
                ->waitForLivewire(fn (Browser $page) => $page->click('@return-add-line'));
            $this->selectReturnItem($browser, 1, $item->id);
            $browser->type('@return-qty-1', '2')->assertInputValue('@return-qty-1', '2')
                ->waitForLivewire(fn (Browser $page) => $page->select('@return-disposition-1', 'HOLD'))
                ->assertSelected('@return-disposition-1', 'HOLD')->keys('@return-disposition-1', '{escape}', '{tab}')
                ->type('@return-reason', 'Khách trả một phần sau ca cũ, có hàng chờ xử lý')->assertInputValue('@return-reason', 'Khách trả một phần sau ca cũ, có hàng chờ xử lý')
                ->waitForLivewire(fn (Browser $page) => $page->click('@return-preview'))->waitFor('@return-confirm');
            $this->ready($browser, 'return-preview-panel');
            $browser->assertSeeIn('@return-preview-total', '45.000 đ')->scrollTo('@return-confirm')->screenshot('B08-return-closed-sale-preview-desktop')
                ->click('@return-confirm')->waitFor('@return-show')->assertSeeIn('@return-financial-status', 'Chờ xử lý tài chính')
                ->assertSee('Bán được')->assertSee('Chờ xử lý')->assertSee($this->lots[0]->lot_code);
            $return = SaleReturn::query()->sole();
            $browser->assertPathIs('/crm/returns/'.$return->id)->resize(768, 1024)->scrollTo('@return-financial-status')->screenshot('B08-return-closed-sale-detail-tablet');
            $this->assertSame($this->shiftId, $return->shift_id);
            $this->assertNotSame($sale->shift_id, $return->shift_id);
            $this->assertSame('3.000', $return->total_qty);
            $this->assertSame('45000', $return->total_effective_amount);
            $this->assertSame('PENDING_REVIEW', $return->financial_status);
            $this->assertSame([$item->lot_id], $return->lines()->distinct()->pluck('lot_id')->all());
            $this->assertSame(['HOLD', 'SELLABLE'], $return->lines()->orderBy('disposition')->pluck('disposition')->all());
            $this->assertSame('2.000', StockBalance::query()->where('lot_id', $item->lot_id)->where('condition', 'HOLD')->sole()->qty);
            $browser->visit('/crm/sales/'.$sale->id)->waitFor('@sale-show')->assertSeeIn('@sale-display-status', 'Đã nhận trả một phần')
                ->assertSee($return->code)->assertMissing('@sale-void')->resize(1280, 900)->screenshot('B08-source-sale-after-return-desktop');
            $browser->visit('/crm/shifts/'.$snapshot->shift_id.'/close-report')->waitFor('@shift-close-report')
                ->assertSeeIn('@close-cutoff_total_qty', '26.000 kg')->assertSeeIn('@close-actual_total_qty', '26.000 kg');
        });

        $this->assertSame($beforeSale, $sale->fresh()->getAttributes());
        $this->assertSame($beforeSnapshot, $snapshot->fresh()->getAttributes());
        $this->assertSame($lots, Lot::query()->orderBy('id')->get()->map->getAttributes()->all());
        $this->assertDatabaseCount('sale_returns', 1);
        $this->assertDatabaseCount('sale_corrections', 0);
        $this->assertDatabaseCount('waste_documents', 0);
        $this->assertSame('29.000', StockBalance::query()->sum('qty'));
        $this->assertSame(0, Artisan::call('crm:reconcile-inventory'));
    }

    public function test_native_lost_return_response_retries_same_frozen_request_once_with_linked_destroy_waste(): void
    {
        [$sale] = $this->soldClosedAndNextShift();
        $item = $sale->items()->orderBy('line_no')->firstOrFail();
        $reason = Reason::factory()->create(['type' => 'WASTE', 'name' => 'Hàng trả hư phải hủy']);

        $this->browse(function (Browser $browser) use ($sale, $item, $reason): void {
            $this->openReturn($browser, $sale);
            $this->selectReturnItem($browser, 0, $item->id);
            $browser->type('@return-qty-0', '1')->assertInputValue('@return-qty-0', '1')
                ->waitForLivewire(fn (Browser $page) => $page->select('@return-disposition-0', 'DESTROY'))
                ->assertSelected('@return-disposition-0', 'DESTROY')->keys('@return-disposition-0', '{escape}', '{tab}')
                ->waitFor('@return-waste-reason-0')->select('@return-waste-reason-0', $reason->id)->assertSelected('@return-waste-reason-0', $reason->id)
                ->keys('@return-waste-reason-0', '{escape}', '{tab}')->type('@return-reason', 'Khách trả hàng hư cần hủy ngay')->assertInputValue('@return-reason', 'Khách trả hàng hư cần hủy ngay')
                ->waitForLivewire(fn (Browser $page) => $page->click('@return-preview'))->waitFor('@return-confirm');
            $this->ready($browser, 'return-preview-panel');
            $before = $this->returnState($browser);
            // Fault only the received response after a real server commit/body.
            // Form input, model state and the result are never synthesized.
            $browser->script(<<<'JS'
                const originalFetch = window.fetch.bind(window);
                window.__crmLostReturnResponse = null;
                window.fetch = async (input, options) => {
                    let request;
                    try { request = JSON.parse(options?.body ?? '{}'); } catch {}
                    if (!request?.components?.some(component => component.calls?.some(call => call.method === 'post'))) return originalFetch(input, options);
                    window.fetch = originalFetch;
                    const response = await originalFetch(input, options);
                    const body = await response.clone().text();
                    window.__crmLostReturnResponse = {status: response.status, bodyReceived: body.length > 0};
                    throw new TypeError('Injected response loss after real return commit.');
                };
                JS);
            $browser->click('@return-confirm')->waitUntil('window.__crmLostReturnResponse?.status === 200 && window.__crmLostReturnResponse.bodyReceived')
                ->waitFor('@return-retry')->assertVisible('@return-lookup')->assertDisabled('@return-qty-0')->assertDisabled('@return-item-0')
                ->scrollTo('@return-retry')->screenshot('B08-return-pending-after-commit-desktop');
            $this->assertSame($before, $this->returnState($browser));
            $this->assertReturnAndWasteOnce($sale->id, $before['requestKey']);
            $browser->click('@return-retry')->waitFor('@return-show')->assertSeeIn('@return-financial-status', 'Chờ xử lý tài chính')
                ->resize(768, 1024)->screenshot('B08-return-retry-same-key-tablet');
            $this->assertReturnAndWasteOnce($sale->id, $before['requestKey']);
        });
        $this->assertSame(0, Artisan::call('crm:reconcile-inventory'));
    }

    public function test_native_price_confirmation_changes_only_remaining_value_and_never_original_sale_or_stock(): void
    {
        [$sale, $snapshot] = $this->soldClosedAndNextShift();
        $before = $snapshot->getAttributes();
        $events = StockEvent::query()->count();
        $this->browse(function (Browser $browser) use ($sale): void {
            $this->openReturn($browser, $sale);
            $browser->visit('/crm/sales/'.$sale->id)->waitFor('@sale-show')->click('@sale-price-correction')->waitFor('@price-correction-form');
            $this->ready($browser, 'price-correction-form');
            $browser->type('@price-correction-price-0', '0')->assertInputValue('@price-correction-price-0', '0')
                ->type('@price-correction-reason', 'Đã xác nhận điều chỉnh giá còn lại về không')->assertInputValue('@price-correction-reason', 'Đã xác nhận điều chỉnh giá còn lại về không')
                ->waitForLivewire(fn (Browser $page) => $page->click('@price-correction-preview'))->waitFor('@price-correction-confirm')
                ->assertSeeIn('@price-correction-preview-total', '-180.000 đ')->assertDisabled('@price-correction-confirm')
                ->check('@price-correction-confirmed')->assertChecked('@price-correction-confirmed')
                ->waitUntil("!document.querySelector('[dusk=\"price-correction-confirm\"]').disabled")
                ->screenshot('B08-price-zero-explicit-confirmation-desktop')->click('@price-correction-confirm')->waitFor('@sale-correction-show')
                ->assertSee('Đã ghi điều chỉnh giá')->assertSee('0 đ/kg')->resize(768, 1024)->screenshot('B08-price-zero-detail-tablet');
            $browser->visit('/crm/sales/'.$sale->id)->waitFor('@sale-show')->assertSeeIn('@sale-total', '180.000 đ')->assertSee('0 đ');
        });
        $this->assertSame('180000', $sale->fresh()->total_amount);
        $this->assertSame($before, $snapshot->fresh()->getAttributes());
        $this->assertSame($events, StockEvent::query()->count());
        $this->assertDatabaseCount('sale_corrections', 1);
        $this->assertDatabaseCount('sale_returns', 0);
        $this->assertSame('26.000', StockBalance::query()->sum('qty'));
    }

    /** Real opening → sale → approved count/close → next OPEN shift fixture.
     * @return array{Sale, ShiftCloseSnapshot}
     */
    private function soldClosedAndNextShift(): array
    {
        $input = ['site_id' => $this->site->id, 'expected_shift_id' => $this->shiftId, 'sale_kind' => 'RETAIL',
            'groups' => [['product_id' => $this->product->id, 'total_qty' => '12', 'unit_price' => '15000']]];
        $preview = app(PreviewSale::class)->handle($this->actor, $input);
        $result = app(PostSale::class)->handle($this->actor, 'web-return-sale', [...$input, 'preview_token' => $preview['preview_token']]);
        $sale = Sale::query()->whereKey($result['document_id'])->firstOrFail();
        $shift = Shift::query()->findOrFail($this->shiftId);
        $begun = app(BeginStockCount::class)->handle($this->actor, 'web-return-count-begin', ['site_id' => $this->site->id, 'expected_shift_id' => $shift->id, 'version' => $shift->version]);
        $count = StockCount::query()->whereKey($begun['document_id'])->firstOrFail();
        app(SaveStockCount::class)->handle($this->actor, $count->id, 'web-return-count-save', ['version' => $count->version,
            'lines' => $count->lines()->orderBy('line_no')->get()->map(fn ($line): array => ['id' => $line->id, 'actual_qty' => $line->book_qty, 'new_waste_qty' => '0'])->all()]);
        app(SubmitStockCount::class)->handle($this->actor, $count->id, 'web-return-count-submit', ['version' => $count->fresh()->version]);
        app(ApproveStockCount::class)->handle($this->actor, $count->id, 'web-return-count-approve', ['version' => $count->fresh()->version]);
        $close = app(CloseShift::class)->handle($this->actor, $shift->id, 'web-return-shift-close', ['version' => $shift->fresh()->version,
            'stock_count_id' => $count->id, 'stock_count_version' => $count->fresh()->version]);
        $snapshot = ShiftCloseSnapshot::query()->whereKey($close['document_id'])->firstOrFail();
        $start = CarbonImmutable::parse($shift->period->end_date)->addDay()->format('Y-m-d');
        $period = app(CreateBusinessPeriod::class)->handle($this->actor, 'web-return-next-period', ['start_date' => $start, 'end_date' => CarbonImmutable::parse($start)->addDay()->format('Y-m-d')]);
        app(ActivateBusinessPeriod::class)->handle($this->actor, 'web-return-next-activate', ['business_period_id' => $period['document_id'], 'version' => 1]);
        $this->shiftId = app(OpenShift::class)->handle($this->actor, 'web-return-next-shift', ['site_id' => $this->site->id, 'business_period_id' => $period['document_id']])['document_id'];

        return [$sale, $snapshot];
    }

    private function openReturn(Browser $browser, Sale $sale): void
    {
        $this->activateBrowser($browser);
        $browser->resize(1280, 900)->visit('/login');
        $this->ready($browser, 'login-button');
        $browser->type('username', $this->actor->username)->assertInputValue('username', $this->actor->username)
            ->type('password', 'password')->assertInputValue('password', 'password')
            ->press('@login-button')->waitForLocation('/crm/dashboard');
        $browser->visit('/crm/sales/'.$sale->id);
        $this->ready($browser, 'sale-show');
        $browser->assertMissing('@sale-void');
        $this->nativeClick($browser, '@sale-return');
        $browser->waitFor('@return-form');
        $this->ready($browser, 'return-form');
    }

    private function selectReturnItem(Browser $browser, int $index, string $itemId): void
    {
        $this->activateBrowser($browser);
        $browser->waitForLivewire(fn (Browser $page) => $page->select('@return-item-'.$index, $itemId))
            ->assertSelected('@return-item-'.$index, $itemId)->keys('@return-item-'.$index, '{escape}', '{tab}');
    }

    /** @return array<string, mixed> */
    private function returnState(Browser $browser): array
    {
        return $browser->script(<<<'JS'
            const root = document.querySelector('[dusk="return-form"]');
            const component = window.Livewire.find(root.getAttribute('wire:id'));
            return {requestKey: component.requestKey, confirmedInput: component.confirmedInput, form: component.form, preview: component.preview};
            JS)[0];
    }

    private function assertReturnAndWasteOnce(string $saleId, string $key): void
    {
        $this->assertDatabaseCount('sale_returns', 1);
        $this->assertDatabaseCount('sale_return_lines', 1);
        $this->assertDatabaseCount('waste_documents', 1);
        $this->assertDatabaseCount('waste_document_lines', 1);
        $this->assertSame(1, StockEvent::query()->where('type', 'SALE_RETURN')->count());
        $this->assertSame(1, StockEvent::query()->where('type', 'WASTE')->count());
        $return = SaleReturn::query()->sole();
        $this->assertSame($saleId, $return->sale_id);
        $this->assertSame($return->id, WasteDocument::query()->sole()->sale_return_id);
        $this->assertSame('26.000', StockBalance::query()->sum('qty'));
        $this->assertSame(1, RequestResult::query()->where('operation', 'sales.return.receive')->where('request_key', $key)->count());
    }
}
