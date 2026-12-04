<?php

namespace Tests\Browser\Core;

use App\Models\Role;
use App\Models\Shift;
use App\Models\Site;
use App\Models\StockEvent;
use App\Models\Transfer;
use App\Models\TransferDiscrepancy;
use App\Models\TransferResolution;
use App\Models\TransferReturnClosure;
use App\Models\TransferReturnConfirmation;
use App\Models\User;
use App\Modules\Inventory\Actions\PostOpeningBalance;
use App\Modules\Inventory\Actions\SaveOpeningBalance;
use App\Modules\Shifts\Actions\OpenShift;
use App\Modules\Transfers\Actions\ConfirmTransferReturnRemainder;
use App\Modules\Transfers\Actions\CreateTransfer;
use App\Modules\Transfers\Actions\CreateTransferReturn;
use App\Modules\Transfers\Actions\DispatchTransfer;
use App\Modules\Transfers\Actions\PreviewDispatch;
use App\Modules\Transfers\Actions\PreviewTransferReceipt;
use App\Modules\Transfers\Actions\ReceiveTransfer;
use App\Modules\Transfers\Actions\ReceiveTransferReturn;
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

    public function test_office_reads_field_return_receipts_and_rejects_physical_return_routes(): void
    {
        $resolution = $this->createReturnInField();
        $this->receiveInField($resolution, '0.4', 'SELLABLE');
        $this->receiveInField($resolution, '0.6', 'HOLD');
        $events = StockEvent::count();
        $this->browse(function (Browser $browser) use ($resolution): void {
            $this->loginAt($browser, $this->sourceOperator);
            $browser->visit($this->showPath($resolution));
            $this->ready($browser, 'transfer-return-show');
            $browser->assertSeeIn('@return-received_qty', '1.000 kg')->assertSeeIn('@return-reserved_qty', '0.000 kg')
                ->assertSee('Tạm giữ')->assertMissing('@return-receive')->assertMissing('@return-confirm-remainder')
                ->resize(768, 1024)->screenshot('B10-office-return-history-tablet');
            foreach (['/crm/transfers/'.$this->transfer->id.'/return', $this->showPath($resolution).'/receive',
                $this->showPath($resolution).'/confirm-remainder'] as $path) {
                $browser->visit($path)->assertSee('Thực hiện thao tác này trên ứng dụng Flutter.');
            }
        });
        $this->assertSame($events, StockEvent::count());
        $this->assertDatabaseCount('transfer_return_receipts', 2);
        $this->assertSame(0, Artisan::call('crm:reconcile-inventory'));
    }

    public function test_office_closes_a_remainder_after_the_field_source_confirms_it(): void
    {
        $resolution = $this->createReturnInField();
        $this->receiveInField($resolution, '0.4', 'SELLABLE');
        app(ConfirmTransferReturnRemainder::class)->handle($this->sourceOperator, $this->transfer->id, $resolution->id,
            'web-field-confirm-remainder', ['version' => $this->transfer->fresh()->version, 'resolution_version' => $resolution->fresh()->version,
                'expected_shift_id' => $this->shiftId, 'proof_note' => 'Nguồn xác minh còn 0,6kg chưa nhận.']);
        $confirmation = TransferReturnConfirmation::sole();
        $events = StockEvent::count();
        $this->browse(function (Browser $browser) use ($resolution, $confirmation): void {
            $this->loginAt($browser, $this->destinationOperator);
            $browser->visit($this->showPath($resolution));
            $this->ready($browser, 'transfer-return-show');
            $browser->assertMissing('@return-receive')->assertMissing('@return-confirm-remainder')
                ->click('@return-close-remainder')->waitFor('@transfer-return-form');
            $this->ready($browser, 'transfer-return-form');
            $browser->select('@return-confirmation', $confirmation->id)->keys('@return-confirmation', '{escape}', '{tab}')
                ->type('@return-reason', 'Đối soát đóng phần chờ, tiếp tục theo dõi tại TRANSIT.');
            $this->postReviewed($browser);
            $browser->assertSeeIn('@return-status', 'Đã đóng phần chưa nhận')->assertSeeIn('@return-released_qty', '0.600 kg')
                ->assertPresent('@return-closure')->screenshot('B10-office-close-remainder-desktop');
        });
        $this->assertSame($events, StockEvent::count());
        $this->assertSame($this->destinationOperator->id, TransferReturnClosure::sole()->closed_by);
        $this->assertSame('0.600', $this->state()['totals']['transit_qty']);
        $this->assertSame('0.600', $this->state()['totals']['free_qty']);
        $this->assertSame(0, Artisan::call('crm:reconcile-inventory'));
    }

    private function operator(Site $site, string $name): User
    {
        $user = User::factory()->create(['name' => $name]);
        $user->roles()->attach(Role::where('code', 'manager')->sole());
        $user->sites()->attach($site);

        return $user;
    }

    private function createReturnInField(): TransferResolution
    {
        $short = TransferDiscrepancy::sole();
        app(CreateTransferReturn::class)->handle($this->destinationOperator, $this->transfer->id, 'web-field-return-create', [
            'type' => 'RETURN_TO_SOURCE', 'version' => $this->transfer->fresh()->version, 'expected_shift_id' => $this->destinationShift,
            'code' => 'WEB-FIELD-RETURN', 'transfer_line_id' => $short->transfer_line_id, 'discrepancy_id' => $short->id,
            'qty' => '1', 'handed_over_by' => 'Người giao tại hiện trường', 'reason' => 'Trả phần TRANSIT chưa nhận về nguồn.',
        ]);

        return TransferResolution::sole();
    }

    private function receiveInField(TransferResolution $resolution, string $qty, string $condition): void
    {
        app(ReceiveTransferReturn::class)->handle($this->sourceOperator, $this->transfer->id, $resolution->id, 'web-field-receive-'.$qty, [
            'version' => $this->transfer->fresh()->version, 'resolution_version' => $resolution->fresh()->version,
            'expected_shift_id' => $this->shiftId, 'receipt_ref' => 'field-weighing-'.$qty, 'qty' => $qty,
            'condition' => $condition, 'notes' => 'Số cân từ hiện trường.',
        ]);
    }

    private function postReviewed(Browser $browser): void
    {
        $browser->waitForLivewire(fn (Browser $page) => $page->click('@return-review'))->waitFor('@return-post');
        $this->ready($browser, 'transfer-return-form');
        $browser->click('@return-post')->waitFor('@transfer-return-show');
    }

    private function loginAt(Browser $browser, User $actor): void
    {
        $this->activateBrowser($browser);
        $browser->resize(1280, 900)->visit('/login');
        $this->ready($browser, 'login-button');
        $browser->type('username', $actor->username)->assertInputValue('username', $actor->username)->type('password', 'password')
            ->assertInputValue('password', 'password')->click('@login-button')->waitForLocation('/crm/dashboard');
        $browser->assertMissing('@site-switcher');
    }

    private function showPath(TransferResolution $resolution): string
    {
        return '/crm/transfers/'.$this->transfer->id.'/returns/'.$resolution->id;
    }

    /** @return array<string, mixed> */
    private function state(): array
    {
        return app(TransferLineState::class)->read($this->transfer->fresh());
    }
}
