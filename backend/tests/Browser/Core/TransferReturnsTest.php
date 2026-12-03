<?php

namespace Tests\Browser\Core;

use App\Models\Role;
use App\Models\Shift;
use App\Models\Site;
use App\Models\StockBalance;
use App\Models\StockEvent;
use App\Models\Transfer;
use App\Models\TransferDiscrepancy;
use App\Models\TransferResolution;
use App\Models\TransferReturnClosure;
use App\Models\TransferReturnConfirmation;
use App\Models\TransferReturnReceipt;
use App\Models\User;
use App\Modules\Inventory\Actions\PostOpeningBalance;
use App\Modules\Inventory\Actions\SaveOpeningBalance;
use App\Modules\Shifts\Actions\OpenShift;
use App\Modules\Transfers\Actions\CreateTransfer;
use App\Modules\Transfers\Actions\DispatchTransfer;
use App\Modules\Transfers\Actions\PreviewDispatch;
use App\Modules\Transfers\Actions\PreviewTransferReceipt;
use App\Modules\Transfers\Actions\ReceiveTransfer;
use App\Modules\Transfers\Services\TransferLineState;
use Illuminate\Support\Facades\Artisan;
use Laravel\Dusk\Browser;
use PHPUnit\Framework\Attributes\Group;
use Tests\Browser\Support\SalesBrowserTestCase;

#[Group('crm-core')]
#[Group('crm-b10')]
class TransferReturnsTest extends SalesBrowserTestCase
{
    private Site $destination;

    private string $destinationShift;

    private User $sourceOperator;

    private User $destinationOperator;

    private Transfer $transfer;

    protected function setUp(): void
    {
        parent::setUp();
        $this->destination = Site::factory()->create(['code' => 'WEB-RETURN-DEST', 'name' => 'Điểm lập trả nguồn']);
        $this->actor->sites()->attach($this->destination);
        $opening = app(SaveOpeningBalance::class)->handle($this->actor, 'web-return-opening-save', [
            'site_id' => $this->destination->id, 'code' => 'WEB-RETURN-ZERO', 'opening_at' => now()->subMinute()->format('Y-m-d\\TH:i:s.u\\Z'),
            'counted_total_qty' => '0', 'count_confirmed' => true, 'lines' => [],
        ]);
        app(PostOpeningBalance::class)->handle($this->actor, 'web-return-opening-post', ['opening_balance_id' => $opening['document_id'], 'version' => 1]);
        $this->destinationShift = app(OpenShift::class)->handle($this->actor, 'web-return-destination-shift', ['site_id' => $this->destination->id,
            'business_period_id' => Shift::findOrFail($this->shiftId)->business_period_id])['document_id'];
        $created = app(CreateTransfer::class)->handle($this->actor, 'web-return-transfer-create', ['source_site_id' => $this->site->id,
            'destination_site_id' => $this->destination->id, 'lines' => [['lot_id' => $this->lots[1]->id, 'qty' => '20']]]);
        $this->transfer = Transfer::findOrFail($created['document_id']);
        $dispatch = ['version' => $this->transfer->version, 'expected_shift_id' => $this->shiftId];
        $dispatch['preview_token'] = app(PreviewDispatch::class)->handle($this->actor, $this->transfer->id, $dispatch)['preview_token'];
        app(DispatchTransfer::class)->handle($this->actor, $this->transfer->id, 'web-return-dispatch', $dispatch);
        $this->transfer->refresh();
        $receive = ['version' => $this->transfer->version, 'expected_shift_id' => $this->destinationShift,
            'receipt_ref' => 'web-return-destination-19', 'inspection_completed' => true, 'notes' => 'Đã kiểm hết, còn một kg chưa ghi nhận để trả nguồn.',
            'lines' => [['transfer_line_id' => $this->transfer->lines()->sole()->id, 'declared_qty' => '19',
                'allocations' => [['condition' => 'SELLABLE', 'qty' => '19']]]]];
        $receive['preview_token'] = app(PreviewTransferReceipt::class)->handle($this->actor, $this->transfer->id, $receive)['preview_token'];
        app(ReceiveTransfer::class)->handle($this->actor, $this->transfer->id, 'web-return-destination-receive', $receive);
        $this->transfer->refresh();
        $this->sourceOperator = $this->operator($this->site, 'Nguồn nhận hàng trả');
        $this->destinationOperator = $this->operator($this->destination, 'Đích giao hàng trả');
    }

    public function test_two_endpoint_operators_reserve_one_kg_and_source_weighs_point_four_then_point_six_without_duplication(): void
    {
        $originalLot = $this->lots[1]->getAttributes();
        $this->browse(function (Browser $destinationBrowser, Browser $sourceBrowser): void {
            $resolution = $this->createReturnInBrowser($destinationBrowser);
            $events = StockEvent::count();
            $this->assertSame($this->destinationOperator->id, $resolution->created_by);
            $this->assertSame('1.000', $this->state()['totals']['reserved_qty']);
            $this->assertSame('1.000', $this->state()['totals']['transit_qty']);
            $this->assertSame('10.000', $this->qty($this->site, 'SELLABLE'));
            $this->loginAt($sourceBrowser, $this->sourceOperator, $this->site);
            $this->receiveInBrowser($sourceBrowser, $resolution, '0.4', 'SELLABLE');
            $sourceBrowser->assertSeeIn('@return-received_qty', '0.400 kg')->assertSeeIn('@return-reserved_qty', '0.600 kg')
                ->screenshot('B10-source-partial-receipt-desktop');
            $this->assertSame('10.400', $this->qty($this->site, 'SELLABLE'));
            $this->assertSame($events + 1, StockEvent::count());
            $this->receiveInBrowser($sourceBrowser, $resolution, '0.6', 'HOLD');
            $sourceBrowser->assertSeeIn('@return-status', 'Nguồn đã nhận đủ')->assertSeeIn('@return-received_qty', '1.000 kg')
                ->assertSeeIn('@return-reserved_qty', '0.000 kg')->resize(768, 1024)->screenshot('B10-source-full-receipt-tablet');
            $this->assertSame('10.400', $this->qty($this->site, 'SELLABLE'));
            $this->assertSame('0.600', $this->qty($this->site, 'HOLD'));
            $this->assertSame('19.000', $this->qty($this->destination, 'SELLABLE'));
            $this->assertSame('0.000', $this->state()['totals']['transit_qty']);
            $this->assertSame('RESOLVED', TransferDiscrepancy::sole()->status);
            $this->assertSame($events + 2, StockEvent::count());
            $this->assertDatabaseCount('transfer_return_receipts', 2);
            $this->assertSame(2, TransferReturnReceipt::where('posted_by', $this->sourceOperator->id)->count());
            $this->assertSame(2, TransferReturnReceipt::distinct()->count('receipt_ref'));
        });
        $this->assertSame($originalLot, $this->lots[1]->fresh()->getAttributes());
        $this->assertSame(0, Artisan::call('crm:reconcile-inventory'));
    }

    public function test_source_confirms_unreceived_remainder_and_destination_closes_it_without_erasing_transit(): void
    {
        $this->browse(function (Browser $destinationBrowser, Browser $sourceBrowser): void {
            $resolution = $this->createReturnInBrowser($destinationBrowser);
            $this->loginAt($sourceBrowser, $this->sourceOperator, $this->site);
            $this->receiveInBrowser($sourceBrowser, $resolution, '0.4', 'SELLABLE');
            $events = StockEvent::count();
            $this->activateBrowser($sourceBrowser);
            $sourceBrowser->click('@return-confirm-remainder')->waitFor('@transfer-return-form');
            $this->ready($sourceBrowser, 'transfer-return-form');
            $sourceBrowser->type('@return-proof', 'Đã nhận 0,4 kg; người giao và nguồn xác nhận 0,6 kg còn chưa nhận.')
                ->assertInputValue('@return-proof', 'Đã nhận 0,4 kg; người giao và nguồn xác nhận 0,6 kg còn chưa nhận.');
            $this->postReviewed($sourceBrowser);
            $sourceBrowser->assertSee('Căn cứ hiện tại')->screenshot('B10-source-confirm-remainder-desktop');
            $this->assertSame($events, StockEvent::count());
            $confirmation = TransferReturnConfirmation::sole();
            $this->assertSame($this->sourceOperator->id, $confirmation->confirmed_by);
            $this->activateBrowser($destinationBrowser);
            $destinationBrowser->visit($this->showPath($resolution))->waitFor('@transfer-return-show')->click('@return-close-remainder')
                ->waitFor('@transfer-return-form');
            $this->ready($destinationBrowser, 'transfer-return-form');
            $destinationBrowser->select('@return-confirmation', $confirmation->id)->assertSelected('@return-confirmation', $confirmation->id)
                ->keys('@return-confirmation', '{escape}', '{tab}')->type('@return-reason', 'Hai đầu thống nhất đóng phần chờ; 0,6 kg tiếp tục đối soát tại TRANSIT.')
                ->assertInputValue('@return-reason', 'Hai đầu thống nhất đóng phần chờ; 0,6 kg tiếp tục đối soát tại TRANSIT.');
            $this->postReviewed($destinationBrowser);
            $destinationBrowser->assertSeeIn('@return-status', 'Đã đóng phần chưa nhận')->assertSeeIn('@return-received_qty', '0.400 kg')
                ->assertSeeIn('@return-reserved_qty', '0.000 kg')->assertSeeIn('@return-released_qty', '0.600 kg')
                ->assertPresent('@return-closure')->resize(768, 1024)->screenshot('B10-destination-close-remainder-tablet');
            $this->assertSame('0.600', $this->state()['totals']['transit_qty']);
            $this->assertSame('0.600', $this->state()['totals']['free_qty']);
            $this->assertSame('0.600', TransferDiscrepancy::sole()->unresolved_qty);
            $this->assertSame('10.400', $this->qty($this->site, 'SELLABLE'));
            $this->assertSame($this->destinationOperator->id, TransferReturnClosure::sole()->closed_by);
            $this->assertSame($events, StockEvent::count());
            $this->assertDatabaseCount('transfer_return_receipts', 1);
        });
        $this->assertSame(0, Artisan::call('crm:reconcile-inventory'));
    }

    private function operator(Site $site, string $name): User
    {
        $user = User::factory()->create(['name' => $name]);
        $user->roles()->attach(Role::where('code', 'manager')->sole());
        $user->sites()->attach($site);

        return $user;
    }

    private function createReturnInBrowser(Browser $browser): TransferResolution
    {
        $this->loginAt($browser, $this->destinationOperator, $this->destination);
        $browser->visit('/crm/transfers/'.$this->transfer->id)->waitFor('@transfer-show')->click('@transfer-return-create')->waitFor('@transfer-return-form');
        $this->ready($browser, 'transfer-return-form');
        $browser->select('@return-discrepancy', TransferDiscrepancy::sole()->id)->keys('@return-discrepancy', '{escape}', '{tab}')
            ->type('@return-qty', '1')->assertInputValue('@return-qty', '1')
            ->type('@return-handed-over', 'Người giao thử hai đầu')->assertInputValue('@return-handed-over', 'Người giao thử hai đầu')
            ->type('@return-reason', 'Chuyển một kg chưa nhận vào sổ trở lại nguồn.')->assertInputValue('@return-reason', 'Chuyển một kg chưa nhận vào sổ trở lại nguồn.');
        $events = StockEvent::count();
        $this->postReviewed($browser);
        $browser->assertSeeIn('@return-status', 'Chờ nguồn nhận')->assertSeeIn('@return-reserved_qty', '1.000 kg');
        $this->assertSame($events, StockEvent::count());

        return TransferResolution::sole();
    }

    private function receiveInBrowser(Browser $browser, TransferResolution $resolution, string $qty, string $condition): void
    {
        $this->activateBrowser($browser);
        $browser->visit($this->showPath($resolution))->waitFor('@transfer-return-show')->click('@return-receive')->waitFor('@transfer-return-form');
        $this->ready($browser, 'transfer-return-form');
        $browser->type('@return-qty', $qty)->assertInputValue('@return-qty', $qty)->select('@return-condition', $condition)
            ->assertSelected('@return-condition', $condition)->keys('@return-condition', '{escape}', '{tab}');
        $this->postReviewed($browser);
    }

    private function postReviewed(Browser $browser): void
    {
        $browser->waitForLivewire(fn (Browser $page) => $page->click('@return-review'))->waitFor('@return-post');
        $this->ready($browser, 'transfer-return-form');
        $browser->click('@return-post')->waitFor('@transfer-return-show');
    }

    private function loginAt(Browser $browser, User $actor, Site $site): void
    {
        $this->activateBrowser($browser);
        $browser->resize(1280, 900)->visit('/login');
        $this->ready($browser, 'login-button');
        $browser->type('username', $actor->username)->assertInputValue('username', $actor->username)->type('password', 'password')
            ->assertInputValue('password', 'password')->click('@login-button')->waitForLocation('/crm/dashboard');
        $this->ready($browser, 'site-switcher');
        $browser->select('@site-select', $site->id)->keys('@site-select', '{escape}', '{tab}');
        $expected = json_encode($site->id, JSON_THROW_ON_ERROR);
        $browser->waitUntil("window.Livewire.find(document.querySelector('[dusk=\"site-switcher\"]').getAttribute('wire:id')).siteId === ".$expected);
        $browser->waitForLivewire(fn (Browser $page) => $page->click('@site-confirm')->waitForDialog()->acceptDialog());
        $browser->waitFor('@site-switcher')->assertSelected('@site-select', $site->id);
    }

    private function showPath(TransferResolution $resolution): string
    {
        return '/crm/transfers/'.$this->transfer->id.'/returns/'.$resolution->id;
    }

    private function qty(Site $site, string $condition): string
    {
        return StockBalance::whereHas('location', fn ($query) => $query->where('type', 'SITE')->where('site_id', $site->id))
            ->where('lot_id', $this->lots[1]->id)->where('condition', $condition)->value('qty') ?? '0.000';
    }

    /** @return array<string, mixed> */
    private function state(): array
    {
        return app(TransferLineState::class)->read($this->transfer->fresh());
    }
}
