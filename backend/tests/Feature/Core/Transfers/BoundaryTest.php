<?php

namespace Tests\Feature\Core\Transfers;

use App\Models\Lot;
use App\Models\Reason;
use App\Models\Shift;
use App\Models\StockCount;
use App\Models\StockEvent;
use App\Models\TransferDiscrepancy;
use App\Models\TransferReceipt;
use App\Models\TransferTransitWaste;
use App\Modules\Inventory\Actions\BeginStockCount;
use App\Modules\Inventory\Actions\CancelStockCount;
use App\Modules\Sales\Actions\PostSale;
use App\Modules\Sales\Actions\PreviewSale;
use App\Modules\Shifts\Actions\ActivateBusinessPeriod;
use App\Modules\Shifts\Actions\CreateBusinessPeriod;
use App\Modules\Shifts\Actions\OpenShift;
use App\Modules\Transfers\Actions\DispatchTransfer;
use App\Modules\Transfers\Actions\PreviewTransitWaste;
use App\Modules\Transfers\Actions\ReceiveTransfer;
use App\Modules\Transfers\Actions\RecordTransitWaste;
use App\Support\Clock\Clock;
use DateTimeImmutable;
use Illuminate\Support\Facades\Artisan;
use Tests\Unit\Shared\FrozenClock;

class BoundaryTest extends TransferTestCase
{
    public function test_dispatch_can_leave_while_destination_counts_but_receipt_waits_for_an_open_destination(): void
    {
        $this->transferStock();
        $count = app(BeginStockCount::class)->handle($this->actor, 'destination-count', ['site_id' => $this->destination->id,
            'expected_shift_id' => $this->destinationShift, 'version' => Shift::findOrFail($this->destinationShift)->version]);
        $transfer = $this->createTransfer();
        $this->dispatchTransfer($transfer);
        $events = StockEvent::count();
        $this->domain('SHIFT_COUNTING', fn () => $this->receiveTransfer($transfer));
        $this->assertSame($events, StockEvent::count());
        $this->assertDatabaseCount('transfer_receipts', 0);
        $this->assertSame('20.000', $this->transferState($transfer)['totals']['transit_qty']);
        $this->assertSame('0.000', $this->siteQty($this->destination));
        $document = StockCount::findOrFail($count['document_id']);
        $this->assertSame('0.000', $document->cutoff_total_qty);
        app(CancelStockCount::class)->handle($this->actor, $document->id, 'destination-count-cancel', ['version' => $document->version]);
        $this->receiveTransfer($transfer);
        $this->assertSame('20.000', $this->siteQty($this->destination));
        $this->assertSame(0, Artisan::call('crm:reconcile-inventory'));
    }

    public function test_an_already_confirmed_receipt_cannot_post_after_destination_enters_counting(): void
    {
        $this->transferStock();
        $transfer = $this->createTransfer();
        $this->dispatchTransfer($transfer);
        $input = $this->confirmedReceipt($transfer, $this->receiptInput($transfer));
        app(BeginStockCount::class)->handle($this->actor, 'destination-count-after-preview', ['site_id' => $this->destination->id,
            'expected_shift_id' => $this->destinationShift, 'version' => Shift::findOrFail($this->destinationShift)->version]);
        $this->domain('SHIFT_COUNTING', fn () => app(ReceiveTransfer::class)->handle($this->actor, $transfer->id, 'receipt-after-count', $input));
        $this->assertDatabaseMissing('request_results', ['request_key' => 'receipt-after-count']);
        $this->assertDatabaseCount('transfer_receipts', 0);
        $this->assertSame('20.000', $this->transferState($transfer)['totals']['transit_qty']);
    }

    public function test_ac28_receipts_use_destination_period_and_replay_survives_closed_source_and_new_period(): void
    {
        $this->transferStock();
        $oldPeriod = Shift::findOrFail($this->shift)->business_period_id;
        $transfer = $this->createTransfer();
        $dispatchInput = $this->confirmedDispatch($transfer);
        $dispatch = app(DispatchTransfer::class)->handle($this->actor, $transfer->id, 'cross-period-dispatch', $dispatchInput);
        $transfer->refresh();
        $this->closeCount($this->approveCount($this->saveCount($this->beginCount())));
        app()->instance(Clock::class, new FrozenClock(new DateTimeImmutable('2026-12-03T01:00:00Z')));
        $next = app(CreateBusinessPeriod::class)->handle($this->actor, 'next-period-create', ['start_date' => '2026-12-03', 'end_date' => '2026-12-04']);
        app(ActivateBusinessPeriod::class)->handle($this->actor, 'next-period-activate', ['business_period_id' => $next['document_id'], 'version' => 1]);
        $newSourceShift = app(OpenShift::class)->handle($this->actor, 'next-source-open', ['site_id' => $this->site->id, 'business_period_id' => $next['document_id']]);
        $this->assertNotSame($oldPeriod, Shift::findOrFail($newSourceShift['document_id'])->business_period_id);
        $firstInput = $this->confirmedReceipt($transfer, $this->receiptInput($transfer, '12', 'cross-period-12'));
        $first = app(ReceiveTransfer::class)->handle($this->actor, $transfer->id, 'cross-period-first', $firstInput);
        $this->assertSame($oldPeriod, $first['business_period_id']);
        $this->assertSame($this->destinationShift, $first['shift_id']);
        $this->assertSame($oldPeriod, $transfer->fresh()->dispatch_business_period_id);
        $this->assertSameResult($dispatch, app(DispatchTransfer::class)->handle($this->actor, $transfer->id, 'cross-period-dispatch', $dispatchInput));
        $this->assertSameResult($first, app(ReceiveTransfer::class)->handle($this->actor, $transfer->id, 'cross-period-first', $firstInput));
        $transfer->refresh();
        // The destination now closes its old period with only 12 kg received;
        // the remaining eight stay in TRANSIT until its next real shift.
        $sourceSite = $this->site;
        $sourceShift = $this->shift;
        $this->site = $this->destination;
        $this->shift = $this->destinationShift;
        $destinationCount = $this->beginCount('destination-old-period-count');
        $destinationCount = $this->saveCount($destinationCount, key: 'destination-old-period-save');
        $this->closeCount($this->approveCount($destinationCount), 'destination-old-period-close');
        $this->site = $sourceSite;
        $this->shift = $sourceShift;
        $this->destinationShift = app(OpenShift::class)->handle($this->actor, 'next-destination-open',
            ['site_id' => $this->destination->id, 'business_period_id' => $next['document_id']])['document_id'];
        $this->assertSameResult($first, app(ReceiveTransfer::class)->handle($this->actor, $transfer->id, 'cross-period-first', $firstInput));
        $this->receiveTransfer($transfer, $this->receiptInput($transfer, '8', 'cross-period-8'), 'cross-period-second');
        $second = TransferReceipt::where('receipt_ref', 'cross-period-8')->sole();
        $this->assertSame($next['document_id'], $second->business_period_id);
        $this->assertSame($this->destinationShift, $second->shift_id);
        $this->assertSame('COMPLETED', $transfer->status);
        $this->assertSame(2, TransferReceipt::count());
        $this->assertSame('20.000', $this->siteQty($this->destination));
        $this->assertSame(0, Artisan::call('crm:reconcile-inventory'));
    }

    public function test_ac22_ac26_nineteen_received_and_one_missing_require_explicit_waste_before_completion(): void
    {
        $this->transferStock();
        $transfer = $this->createTransfer();
        $this->dispatchTransfer($transfer);
        $input = $this->receiptInput($transfer, '19', 'nineteen-found');
        $input['inspection_completed'] = true;
        $input['notes'] = 'Đã kiểm xong, còn thiếu một kg chưa xác định nguyên nhân';
        $this->receiveTransfer($transfer, $input);
        $short = TransferDiscrepancy::sole();
        $this->assertSame('SHORT', $short->type);
        $this->assertSame('1.000', $short->unresolved_qty);
        $this->assertSame('1.000', $this->transferState($transfer)['totals']['transit_qty']);
        $this->assertSame('19.000', $this->siteQty($this->destination));
        $this->assertNotSame('COMPLETED', $transfer->status);
        $this->assertDatabaseCount('transfer_transit_wastes', 0);
        $reason = Reason::factory()->create(['type' => 'WASTE']);
        $waste = ['version' => $transfer->version, 'responsibility_site_id' => $this->site->id, 'expected_shift_id' => $this->shift,
            'transfer_line_id' => $short->transfer_line_id, 'discrepancy_id' => $short->id, 'qty' => '1', 'reason_id' => $reason->id];
        $waste['preview_token'] = app(PreviewTransitWaste::class)->handle($this->actor, $transfer->id, $waste)['preview_token'];
        $result = app(RecordTransitWaste::class)->handle($this->actor, $transfer->id, 'missing-one-waste', $waste);
        $this->assertSameResult($result, app(RecordTransitWaste::class)->handle($this->actor, $transfer->id, 'missing-one-waste', $waste));
        $this->assertSame('1.000', TransferTransitWaste::sole()->qty);
        $this->assertSame('COMPLETED', $transfer->fresh()->status);
        $this->assertSame('RESOLVED', $short->fresh()->status);
        $this->assertSame('0.000', $this->transferState($transfer)['totals']['transit_qty']);
        $this->assertSame('19.000', $this->siteQty($this->destination));
        $this->assertSame(0, Artisan::call('crm:reconcile-inventory'));
    }

    public function test_ac27_received_old_lot_is_really_sold_before_a_newer_local_lot(): void
    {
        $this->transferStock(['8', '30']);
        $old = $this->createTransfer('8', 0, 'old-lot-transfer');
        $new = $this->createTransfer('30', 1, 'new-lot-transfer');
        $this->dispatchTransfer($new, 'new-lot-dispatch');
        $this->receiveTransfer($new, $this->receiptInput($new, '30', 'new-lot-receipt'), 'new-lot-receive');
        $before = $this->lots[0]->getAttributes();
        $this->dispatchTransfer($old, 'old-lot-dispatch');
        $this->receiveTransfer($old, $this->receiptInput($old, '8', 'old-lot-receipt'), 'old-lot-receive');
        $input = ['site_id' => $this->destination->id, 'expected_shift_id' => $this->destinationShift,
            'sale_kind' => 'RETAIL', 'customer_id' => null,
            'groups' => [['product_id' => $this->product->id, 'total_qty' => '12', 'unit_price' => '15000']]];
        $preview = app(PreviewSale::class)->handle($this->actor, $input);
        $this->assertSame([$this->lots[0]->id, $this->lots[1]->id], array_column($preview['groups'][0]['items'], 'lot_id'));
        $this->assertSame(['8.000', '4.000'], array_column($preview['groups'][0]['items'], 'qty'));
        $sale = app(PostSale::class)->handle($this->actor, 'sale-received-lots', [...$input, 'preview_token' => $preview['preview_token']]);
        $this->assertSame('180000', $sale['total_amount']);
        $this->assertSame('0.000', $this->siteQty($this->destination));
        $this->assertSame('26.000', $this->siteQty($this->destination, lot: 1));
        $this->assertSame($before, Lot::findOrFail($this->lots[0]->id)->getAttributes());
        $this->assertSame(0, Artisan::call('crm:reconcile-inventory'));
    }
}
