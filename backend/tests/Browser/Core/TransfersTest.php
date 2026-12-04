<?php

namespace Tests\Browser\Core;

use App\Models\Shift;
use App\Models\Site;
use App\Models\StockEvent;
use App\Models\Transfer;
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

#[Group('crm-core')]
#[Group('crm-b09')]
class TransfersTest extends SalesBrowserTestCase
{
    private Site $destination;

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
        app(OpenShift::class)->handle($this->actor, 'web-transfer-destination-shift', ['site_id' => $this->destination->id,
            'business_period_id' => Shift::findOrFail($this->shiftId)->business_period_id])['document_id'];
    }

    public function test_office_browses_transit_totals_and_filters_without_field_operation_links(): void
    {
        $transfer = $this->dispatchedFixture();
        $events = StockEvent::count();
        $this->browse(function (Browser $browser) use ($transfer): void {
            $this->loginAt($browser);
            $browser->visit('/crm/transfers');
            $this->ready($browser, 'transfers-index');
            $browser->assertSee($transfer->code)->assertMissing('@transfer-create')
                ->waitForLivewire(fn (Browser $page) => $page->select('@transfer-site-filter', $this->destination->id)
                    ->keys('@transfer-site-filter', '{escape}', '{tab}'));
            $browser->clickLink($transfer->code)->waitFor('@transfer-show');
            $this->ready($browser, 'transfer-show');
            $browser->assertSeeIn('@transfer-total-transit_qty', '20.000 kg')->assertMissing('@transfer-edit')
                ->assertMissing('@transfer-dispatch')->assertMissing('@transfer-receive')->assertMissing('@transfer-inspection')
                ->assertMissing('@transfer-return-create')->assertMissing('@transfer-waste')->resize(768, 1024)
                ->screenshot('B09-office-transfer-read-tablet');
        });
        $this->assertSame($events, StockEvent::count());
        $this->assertSame(0, Artisan::call('crm:reconcile-inventory'));
    }

    public function test_office_direct_urls_reject_physical_transfer_forms(): void
    {
        $transfer = $this->dispatchedFixture();
        $events = StockEvent::count();
        $this->browse(function (Browser $browser) use ($transfer): void {
            $this->loginAt($browser);
            foreach (['/crm/transfers/create', ...array_map(fn ($action) => '/crm/transfers/'.$transfer->id.'/'.$action,
                ['edit', 'dispatch', 'receive', 'inspection', 'transit-waste'])] as $path) {
                $browser->visit($path)->assertSee('Thực hiện thao tác này trên ứng dụng Flutter.');
            }
        });
        $this->assertSame($events, StockEvent::count());
        $this->assertDatabaseCount('transfer_receipts', 0);
    }

    private function loginAt(Browser $browser): void
    {
        $this->activateBrowser($browser);
        $browser->resize(1280, 900)->visit('/login');
        $this->ready($browser, 'login-button');
        $browser->type('username', $this->actor->username)->assertInputValue('username', $this->actor->username)
            ->type('password', 'password')->assertInputValue('password', 'password')->click('@login-button')->waitForLocation('/crm/dashboard');
        $browser->assertMissing('@site-switcher');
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
}
