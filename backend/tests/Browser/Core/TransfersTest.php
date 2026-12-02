<?php

namespace Tests\Browser\Core;

use App\Models\Reason;
use App\Models\RequestResult;
use App\Models\Shift;
use App\Models\Site;
use App\Models\StockBalance;
use App\Models\StockEvent;
use App\Models\Transfer;
use App\Models\TransferDiscrepancy;
use App\Models\TransferReceipt;
use App\Models\TransferTransitWaste;
use App\Modules\Inventory\Actions\PostOpeningBalance;
use App\Modules\Inventory\Actions\SaveOpeningBalance;
use App\Modules\Shifts\Actions\OpenShift;
use App\Modules\Transfers\Actions\CreateTransfer;
use App\Modules\Transfers\Actions\DispatchTransfer;
use App\Modules\Transfers\Actions\PreviewDispatch;
use Illuminate\Support\Facades\Artisan;
use Laravel\Dusk\Browser;
use PHPUnit\Framework\Attributes\Group;
use Tests\Browser\Support\SalesBrowserTestCase;
use Tests\Support\UsesCommittedTransferDatabase;

#[Group('crm-core')]
#[Group('crm-b09')]
class TransfersTest extends SalesBrowserTestCase
{
    use UsesCommittedTransferDatabase;

    private Site $destination;

    private string $destinationShift;

    protected function setUp(): void
    {
        parent::setUp();
        $this->destination = Site::factory()->create(['code' => 'WEB-DEST', 'name' => 'Điểm nhận điều chuyển']);
        $this->actor->sites()->attach($this->destination);
        $opening = app(SaveOpeningBalance::class)->handle($this->actor, 'web-transfer-zero-save', [
            'site_id' => $this->destination->id, 'code' => 'WEB-TRANSFER-ZERO', 'opening_at' => now()->subMinute()->format('Y-m-d\TH:i:s.u\Z'),
            'counted_total_qty' => '0', 'count_confirmed' => true, 'lines' => [],
        ]);
        app(PostOpeningBalance::class)->handle($this->actor, 'web-transfer-zero-post', ['opening_balance_id' => $opening['document_id'], 'version' => 1]);
        $this->destinationShift = app(OpenShift::class)->handle($this->actor, 'web-transfer-destination-shift', ['site_id' => $this->destination->id,
            'business_period_id' => Shift::findOrFail($this->shiftId)->business_period_id])['document_id'];
    }

    public function test_web07_native_draft_dispatch_mixed_receipt_keeps_unverified_excess_outside_stock(): void
    {
        $original = $this->lots[1]->getAttributes();
        $this->browse(function (Browser $browser): void {
            $this->loginAt($browser, $this->site);
            $browser->visit('/crm/transfers/create');
            $this->ready($browser, 'transfer-draft-form');
            $browser->select('@transfer-destination', $this->destination->id)->assertSelected('@transfer-destination', $this->destination->id)
                ->keys('@transfer-destination', '{escape}', '{tab}')->select('@transfer-lot-0', $this->lots[1]->id)->assertSelected('@transfer-lot-0', $this->lots[1]->id)
                ->keys('@transfer-lot-0', '{escape}', '{tab}')->type('@transfer-qty-0', '20')->assertInputValue('@transfer-qty-0', '20')
                ->waitForLivewire(fn (Browser $page) => $page->click('@transfer-draft-review'))->waitFor('@transfer-draft-confirm');
            $this->assertDatabaseCount('transfers', 0);
            $browser->click('@transfer-draft-confirm')->waitFor('@transfer-show');
            $transfer = Transfer::sole();
            $browser->click('@transfer-dispatch')->waitFor('@transfer-dispatch-form');
            $this->ready($browser, 'transfer-dispatch-form');
            $browser->waitForLivewire(fn (Browser $page) => $page->click('@transfer-dispatch-preview'))->waitFor('@transfer-dispatch-confirm')
                ->assertSeeIn('@transfer-dispatch-preview-total', '20.000 kg')->click('@transfer-dispatch-confirm')->waitFor('@transfer-show')
                ->assertSeeIn('@transfer-total-transit_qty', '20.000 kg')->screenshot('B09-dispatched-transit-desktop');
            $this->chooseSite($browser, $this->destination);
            $browser->waitFor('@transfer-show')->click('@transfer-receive')->waitFor('@transfer-receipt-form');
            $this->ready($browser, 'transfer-receipt-form');
            $browser->type('@transfer-receipt-declared-0', '21')->assertInputValue('@transfer-receipt-declared-0', '21')
                ->type('@transfer-receipt-sellable-0', '12')->assertInputValue('@transfer-receipt-sellable-0', '12')
                ->type('@transfer-receipt-hold-0', '8')->assertInputValue('@transfer-receipt-hold-0', '8')
                ->type('@transfer-receipt-location-0', 'Khu cân giữ riêng')->assertInputValue('@transfer-receipt-location-0', 'Khu cân giữ riêng')
                ->type('@transfer-receipt-reason-0', 'Phần thừa chưa xác minh nguồn')->assertInputValue('@transfer-receipt-reason-0', 'Phần thừa chưa xác minh nguồn')
                ->waitForLivewire(fn (Browser $page) => $page->click('@transfer-receipt-preview'))->waitFor('@transfer-receipt-confirm');
            $this->ready($browser, 'transfer-receipt-preview-panel');
            $browser->assertSeeIn('@transfer-receipt-preview-declared', '21.000 kg')->assertSeeIn('@transfer-receipt-preview-accepted', '20.000 kg')
                ->assertSeeIn('@transfer-receipt-preview-excess', '1.000 kg')->screenshot('B09-mixed-receipt-preview-desktop')
                ->click('@transfer-receipt-confirm')->waitFor('@transfer-show')->assertPathIs('/crm/transfers/'.$transfer->id)
                ->assertSeeIn('@transfer-total-transit_qty', '0.000 kg')->assertSeeIn('@transfer-total-excess_qty', '1.000 kg')
                ->assertSee('Khu cân giữ riêng')->resize(768, 1024)->screenshot('B09-mixed-receipt-detail-tablet');
        });
        $this->assertSame('12.000', $this->destinationQty('SELLABLE'));
        $this->assertSame('8.000', $this->destinationQty('HOLD'));
        $this->assertSame(1, TransferReceipt::sole()->lines()->count());
        $this->assertSame($original, $this->lots[1]->fresh()->getAttributes());
        $this->assertSame(0, Artisan::call('crm:reconcile-inventory'));
    }

    public function test_native_receipt_response_loss_retries_same_receipt_reference_and_key_once(): void
    {
        $transfer = $this->dispatchedFixture();
        $this->browse(function (Browser $browser) use ($transfer): void {
            $this->loginAt($browser, $this->destination);
            $browser->visit('/crm/transfers/'.$transfer->id.'/receive');
            $this->ready($browser, 'transfer-receipt-form');
            $browser->type('@transfer-receipt-declared-0', '12')->assertInputValue('@transfer-receipt-declared-0', '12')
                ->type('@transfer-receipt-sellable-0', '12')->assertInputValue('@transfer-receipt-sellable-0', '12')
                ->waitForLivewire(fn (Browser $page) => $page->click('@transfer-receipt-preview'))->waitFor('@transfer-receipt-confirm');
            $this->ready($browser, 'transfer-receipt-preview-panel');
            $before = $this->receiptState($browser);
            // Fault only the returned HTTP body after the real commit. Native
            // inputs and the Livewire model are never synthesized.
            $browser->script(<<<'JS'
                const originalFetch = window.fetch.bind(window);
                window.__crmLostTransferResponse = null;
                window.fetch = async (input, options) => {
                    let request;
                    try { request = JSON.parse(options?.body ?? '{}'); } catch {}
                    if (!request?.components?.some(component => component.calls?.some(call => call.method === 'post'))) return originalFetch(input, options);
                    window.fetch = originalFetch;
                    const response = await originalFetch(input, options);
                    const body = await response.clone().text();
                    window.__crmLostTransferResponse = {status: response.status, bodyReceived: body.length > 0};
                    throw new TypeError('Injected response loss after real transfer receipt commit.');
                };
                JS);
            $browser->click('@transfer-receipt-confirm')->waitUntil('window.__crmLostTransferResponse?.status === 200 && window.__crmLostTransferResponse.bodyReceived')
                ->waitFor('@transfer-receipt-retry')->assertDisabled('@transfer-receipt-declared-0')->assertDisabled('@transfer-receipt-sellable-0')
                ->screenshot('B09-receipt-pending-after-commit-desktop');
            $this->assertSame($before, $this->receiptState($browser));
            $this->assertReceiptOnce($before);
            $browser->click('@transfer-receipt-retry')->waitFor('@transfer-show')->resize(768, 1024)->screenshot('B09-receipt-retry-same-key-tablet');
            $this->assertReceiptOnce($before);
        });
        $this->assertSame('12.000', $this->destinationQty('SELLABLE'));
        $this->assertSame(0, Artisan::call('crm:reconcile-inventory'));
    }

    public function test_native_check_complete_is_zero_movement_and_waste_has_separate_evidence(): void
    {
        $transfer = $this->dispatchedFixture();
        $reason = Reason::factory()->create(['type' => 'WASTE', 'name' => 'Mất hàng vận chuyển đã xác minh']);
        $before = StockEvent::count();
        $this->browse(function (Browser $browser) use ($transfer, $reason, $before): void {
            $this->loginAt($browser, $this->destination);
            $browser->visit('/crm/transfers/'.$transfer->id.'/inspection');
            $this->ready($browser, 'transfer-inspection-form');
            $browser->type('@transfer-inspection-reason', 'Đã kiểm hết chuyến, hàng chưa đến, cần xác minh')->assertInputValue('@transfer-inspection-reason', 'Đã kiểm hết chuyến, hàng chưa đến, cần xác minh')
                ->waitForLivewire(fn (Browser $page) => $page->click('@transfer-inspection-preview'))->waitFor('@transfer-inspection-confirm')
                ->click('@transfer-inspection-confirm')->waitFor('@transfer-show')->assertSeeIn('@transfer-total-transit_qty', '20.000 kg');
            $this->assertSame($before, StockEvent::count());
            $this->assertDatabaseCount('transfer_receipts', 0);
            $short = TransferDiscrepancy::sole();
            $browser->click('@transfer-waste')->waitFor('@transit-waste-form');
            $this->ready($browser, 'transit-waste-form');
            $browser->select('@transit-waste-discrepancy', $short->id)->assertSelected('@transit-waste-discrepancy', $short->id)
                ->keys('@transit-waste-discrepancy', '{escape}', '{tab}')->type('@transit-waste-qty', '2')->assertInputValue('@transit-waste-qty', '2')
                ->select('@transit-waste-reason', $reason->id)->assertSelected('@transit-waste-reason', $reason->id)->keys('@transit-waste-reason', '{escape}', '{tab}')
                ->waitForLivewire(fn (Browser $page) => $page->click('@transit-waste-preview'))->waitFor('@transit-waste-confirm')
                ->assertSeeIn('@transit-waste-preview-total', '2.000 kg')->screenshot('B09-transit-waste-confirm-desktop')
                ->click('@transit-waste-confirm')->waitFor('@transfer-show')->assertSeeIn('@transfer-total-transit_qty', '18.000 kg')
                ->assertSee($reason->name)->resize(768, 1024)->screenshot('B09-inspection-waste-detail-tablet');
        });
        $this->assertDatabaseCount('transfer_inspections', 1);
        $this->assertDatabaseCount('transfer_transit_wastes', 1);
        $this->assertSame('18.000', TransferDiscrepancy::sole()->unresolved_qty);
        $this->assertSame('0.000', $this->destinationQty('SELLABLE'));
        $this->assertSame($this->destination->id, TransferTransitWaste::sole()->responsibility_site_id);
        $this->assertSame(0, Artisan::call('crm:reconcile-inventory'));
    }

    private function loginAt(Browser $browser, Site $site): void
    {
        $this->activateBrowser($browser);
        $browser->resize(1280, 900)->visit('/login');
        $this->ready($browser, 'login-button');
        $browser->type('email', $this->actor->email)->assertInputValue('email', $this->actor->email)
            ->type('password', 'password')->assertInputValue('password', 'password')->click('@login-button')->waitForLocation('/crm/dashboard');
        $this->chooseSite($browser, $site);
    }

    private function chooseSite(Browser $browser, Site $site): void
    {
        $this->ready($browser, 'site-switcher');
        $browser->select('@site-select', $site->id)->assertSelected('@site-select', $site->id)->keys('@site-select', '{escape}', '{tab}');
        $expected = json_encode($site->id, JSON_THROW_ON_ERROR);
        $browser->waitUntil(<<<JS
            window.Livewire.find(document.querySelector('[dusk="site-switcher"]').getAttribute('wire:id')).siteId === {$expected}
            JS);
        $this->ready($browser, 'site-switcher');
        $browser->waitForLivewire(fn (Browser $page) => $page->click('@site-confirm')->waitForDialog()->acceptDialog());
        $browser->waitFor('@site-switcher')->assertSelected('@site-select', $site->id);
    }

    private function dispatchedFixture(): Transfer
    {
        $result = app(CreateTransfer::class)->handle($this->actor, 'web-transfer-create', ['source_site_id' => $this->site->id,
            'destination_site_id' => $this->destination->id, 'lines' => [['lot_id' => $this->lots[1]->id, 'qty' => '20']]]);
        $transfer = Transfer::findOrFail($result['document_id']);
        $input = ['version' => $transfer->version, 'expected_shift_id' => $this->shiftId];
        $preview = app(PreviewDispatch::class)->handle($this->actor, $transfer->id, $input);
        app(DispatchTransfer::class)->handle($this->actor, $transfer->id, 'web-transfer-dispatch', [...$input, 'preview_token' => $preview['preview_token']]);

        return $transfer->fresh();
    }

    private function destinationQty(string $condition): string
    {
        return StockBalance::whereHas('location', fn ($query) => $query->where('type', 'SITE')->where('site_id', $this->destination->id))
            ->where('lot_id', $this->lots[1]->id)->where('condition', $condition)->value('qty') ?? '0.000';
    }

    /** @return array<string,mixed> */
    private function receiptState(Browser $browser): array
    {
        return $browser->script(<<<'JS'
            const root = document.querySelector('[dusk="transfer-receipt-form"]');
            const component = window.Livewire.find(root.getAttribute('wire:id'));
            return {requestKey: component.requestKey, receiptRef: component.receiptRef, confirmedInput: component.confirmedInput,
                preview: component.preview, pending: component.pending, needsReview: component.needsReview};
            JS)[0];
    }

    /** @param array<string,mixed> $state */
    private function assertReceiptOnce(array $state): void
    {
        $this->assertDatabaseCount('transfer_receipts', 1);
        $this->assertSame($state['receiptRef'], TransferReceipt::sole()->receipt_ref);
        $this->assertSame(1, RequestResult::where('operation', 'transfers.receipt.post')->where('request_key', $state['requestKey'])->count());
        $this->assertSame(1, StockEvent::where('type', 'TRANSFER_RECEIPT')->count());
    }
}
