<?php

namespace Tests\Feature\Core\TransferResolutions;

use App\Models\StockEvent;
use App\Models\TransferDiscrepancy;
use App\Models\TransferResolution;
use App\Models\TransferReturnReceipt;
use App\Modules\Transfers\Actions\CloseTransferReturnRemainder;
use App\Modules\Transfers\Actions\ConfirmTransferReturnRemainder;
use App\Modules\Transfers\Actions\CreateTransferReturn;
use App\Modules\Transfers\Actions\ReceiveTransferReturn;
use Illuminate\Support\Facades\Artisan;

class CommandsTest extends TransferResolutionTestCase
{
    public function test_ac25_ac63_ac64_reserved_one_kg_stays_in_transit_until_source_weighs_point_four_and_point_six(): void
    {
        $transfer = $this->returnFixture();
        $originalLot = $this->lots[0]->getAttributes();
        $before = StockEvent::count();
        $resolution = $this->reserveReturn($transfer);
        $this->assertSame('PENDING_RECEIPT', $resolution['status']);
        $this->assertNull($resolution['stock_event_id']);
        $this->assertSame('0.000', $resolution['received_qty']);
        $this->assertSame('1.000', $resolution['reserved_qty']);
        $this->assertSame($before, StockEvent::count());
        $this->assertSame('19.000', $this->siteQty($this->destination));
        $this->assertSame('0.000', $this->siteQty($this->site));
        $state = $this->transferState($transfer)['totals'];
        $this->assertSame('1.000', $state['transit_qty']);
        $this->assertSame('1.000', $state['reserved_qty']);
        $this->assertSame('0.000', $state['free_qty']);

        $first = $this->receiveReturn($transfer, $resolution, '0.4', 'source-scale-04', 'return-receive-04');
        $this->assertSame('PARTIALLY_RECEIVED', $first['status']);
        $this->assertSame('0.400', $first['received_qty']);
        $this->assertSame('0.600', $first['reserved_qty']);
        $this->assertSame('0.400', $this->siteQty($this->site));
        $this->assertSame('0.600', $this->transferState($transfer)['totals']['transit_qty']);
        $this->assertReturnMovement($first['stock_event_id'], '0.400');

        $second = $this->receiveReturn($transfer, $first, '0.6', 'source-scale-06', 'return-receive-06', 'HOLD');
        $this->assertSame('RECEIVED', $second['status']);
        $this->assertSame('1.000', $second['received_qty']);
        $this->assertSame('0.000', $second['reserved_qty']);
        $this->assertSame('0.400', $this->siteQty($this->site));
        $this->assertSame('0.600', $this->siteQty($this->site, 'HOLD'));
        $this->assertSame('19.000', $this->siteQty($this->destination));
        $this->assertSame('0.000', $this->transferState($transfer)['totals']['transit_qty']);
        $this->assertSame('RESOLVED', TransferDiscrepancy::sole()->status);
        $this->assertReturnMovement($second['stock_event_id'], '0.600', 'HOLD');
        $this->assertSame($before + 2, StockEvent::count());
        $this->assertSame(['source-scale-04', 'source-scale-06'], TransferReturnReceipt::orderBy('receipt_ref')->pluck('receipt_ref')->all());
        $this->assertSame($originalLot, $this->lots[0]->fresh()->getAttributes());
        $this->assertSame(0, Artisan::call('crm:reconcile-inventory'));
    }

    public function test_create_replay_after_destination_shift_closed_keeps_one_resolution_and_one_reservation(): void
    {
        $transfer = $this->returnFixture();
        $input = $this->returnInput($transfer);
        $first = app(CreateTransferReturn::class)->handle($this->actor, $transfer->id, 'return-create-once', $input);
        $sourceSite = $this->site;
        $sourceShift = $this->shift;
        $this->site = $this->destination;
        $this->shift = $this->destinationShift;
        $this->closeCount($this->approveCount($this->saveCount($this->beginCount())));
        $this->site = $sourceSite;
        $this->shift = $sourceShift;
        $events = StockEvent::count();

        $this->assertSameResult($first, app(CreateTransferReturn::class)->handle($this->actor, $transfer->id, 'return-create-once', $input));
        $this->assertSame(1, TransferResolution::count());
        $this->assertSame($events, StockEvent::count());
        $this->assertSame('1.000', $this->transferState($transfer)['totals']['reserved_qty']);
        $this->assertSame('1.000', $this->transferState($transfer)['totals']['transit_qty']);
    }

    public function test_receive_replay_after_source_shift_closed_returns_original_event_and_does_not_restore_stock_twice(): void
    {
        $transfer = $this->returnFixture();
        $resolution = $this->reserveReturn($transfer);
        $input = $this->returnReceiptInput($transfer, $resolution);
        $first = app(ReceiveTransferReturn::class)->handle($this->actor, $transfer->id, $resolution['resolution_id'], 'return-receive-once', $input);
        $this->closeCount($this->approveCount($this->saveCount($this->beginCount())));
        $events = StockEvent::count();

        $this->assertSameResult($first, app(ReceiveTransferReturn::class)->handle($this->actor, $transfer->id, $resolution['resolution_id'], 'return-receive-once', $input));
        $this->assertSame(1, TransferReturnReceipt::count());
        $this->assertSame($events, StockEvent::count());
        $this->assertSame('1.000', $this->siteQty($this->site));
        $this->assertSame('0.000', $this->transferState($transfer)['totals']['transit_qty']);
    }

    public function test_stable_return_code_cannot_be_created_again_with_another_request_key(): void
    {
        $transfer = $this->returnFixture('18');
        $this->reserveReturn($transfer, '1', code: 'BUSINESS-RETURN');
        $events = StockEvent::count();
        $this->domain('TRANSFER_RETURN_CODE_CONFLICT', fn () => app(CreateTransferReturn::class)->handle($this->actor, $transfer->id,
            'another-create-key', $this->returnInput($transfer, '1', 'BUSINESS-RETURN')));
        $this->assertSame(1, TransferResolution::count());
        $this->assertSame($events, StockEvent::count());
        $this->assertSame('1.000', $this->transferState($transfer)['totals']['reserved_qty']);
        $this->assertSame('1.000', $this->transferState($transfer)['totals']['free_qty']);
    }

    public function test_receipt_reference_is_unique_for_a_physical_weighing_even_with_another_request_key(): void
    {
        $transfer = $this->returnFixture();
        $resolution = $this->reserveReturn($transfer);
        $first = $this->receiveReturn($transfer, $resolution, '0.4', 'PHYSICAL-SCALE', 'return-scale-first');
        $events = StockEvent::count();
        $this->domain('TRANSFER_RETURN_RECEIPT_REF_CONFLICT', fn () => $this->receiveReturn($transfer, $first, '0.4', 'PHYSICAL-SCALE', 'return-scale-another-key'));
        $this->assertSame(1, TransferReturnReceipt::count());
        $this->assertSame($events, StockEvent::count());
        $this->assertSame('0.400', $this->siteQty($this->site));
        $this->assertSame('0.600', $this->transferState($transfer)['totals']['transit_qty']);
        $this->assertDatabaseMissing('request_results', ['request_key' => 'return-scale-another-key']);
    }

    public function test_partial_return_close_releases_the_unreceived_reservation_and_preserves_transit_and_evidence(): void
    {
        $transfer = $this->returnFixture();
        $resolution = $this->reserveReturn($transfer);
        $partial = $this->receiveReturn($transfer, $resolution, '0.4');
        $confirmation = app(ConfirmTransferReturnRemainder::class)->handle($this->actor, $transfer->id, $resolution['resolution_id'],
            'return-source-confirm', $this->confirmationInput($transfer, $partial));
        $input = $this->closeRemainderInput($transfer, $partial, $confirmation['confirmation_id']);
        $events = StockEvent::count();
        $closed = app(CloseTransferReturnRemainder::class)->handle($this->actor, $transfer->id, $resolution['resolution_id'], 'return-close', $input);

        $this->assertSame('CLOSED_WITH_REMAINDER', $closed['status']);
        $this->assertSame('0.400', $closed['received_qty']);
        $this->assertSame('0.000', $closed['reserved_qty']);
        $this->assertNull($closed['stock_event_id']);
        $this->assertSame($events, StockEvent::count());
        $this->assertSame('0.400', $this->siteQty($this->site));
        $this->assertSame('19.000', $this->siteQty($this->destination));
        $state = $this->transferState($transfer)['totals'];
        $this->assertSame('0.600', $state['transit_qty']);
        $this->assertSame('0.600', $state['free_qty']);
        $this->assertSame('0.600', $state['short_qty']);
        $this->assertDatabaseHas('transfer_resolutions', ['id' => $resolution['resolution_id'], 'received_qty' => '0.400', 'released_qty' => '0.600']);
        $this->assertDatabaseCount('transfer_return_closures', 1);
        $this->assertSameResult($closed, app(CloseTransferReturnRemainder::class)->handle($this->actor, $transfer->id, $resolution['resolution_id'], 'return-close', $input));
        $this->assertSame(0, Artisan::call('crm:reconcile-inventory'));
    }

    public function test_a_confirmation_cannot_close_a_newer_state_after_another_receipt(): void
    {
        $transfer = $this->returnFixture();
        $resolution = $this->reserveReturn($transfer);
        $partial = $this->receiveReturn($transfer, $resolution, '0.4');
        $confirmation = app(ConfirmTransferReturnRemainder::class)->handle($this->actor, $transfer->id, $resolution['resolution_id'],
            'source-confirm-old-state', $this->confirmationInput($transfer, $partial));
        $newer = $this->receiveReturn($transfer, $partial, '0.1', 'scale-after-confirm', 'receive-after-confirm');
        $events = StockEvent::count();

        $this->domain('TRANSFER_RETURN_CONFIRMATION_STALE', fn () => app(CloseTransferReturnRemainder::class)->handle($this->actor, $transfer->id,
            $resolution['resolution_id'], 'close-stale-confirmation', $this->closeRemainderInput($transfer, $newer, $confirmation['confirmation_id'])));
        $this->assertDatabaseCount('transfer_return_closures', 0);
        $this->assertSame($events, StockEvent::count());
        $this->assertSame('0.500', $this->siteQty($this->site));
        $this->assertSame('0.500', $this->transferState($transfer)['totals']['reserved_qty']);
    }

    public function test_unused_return_can_be_cancelled_only_after_source_confirmation_without_removing_transit(): void
    {
        $transfer = $this->returnFixture();
        $resolution = $this->reserveReturn($transfer);
        $confirmation = app(ConfirmTransferReturnRemainder::class)->handle($this->actor, $transfer->id, $resolution['resolution_id'],
            'source-confirm-not-received', $this->confirmationInput($transfer, $resolution));
        $events = StockEvent::count();
        $closed = app(CloseTransferReturnRemainder::class)->handle($this->actor, $transfer->id, $resolution['resolution_id'],
            'cancel-unused-return', $this->closeRemainderInput($transfer, $resolution, $confirmation['confirmation_id']));
        $this->assertSame('CANCELLED', $closed['status']);
        $this->assertSame('0.000', $closed['received_qty']);
        $this->assertSame('0.000', $closed['reserved_qty']);
        $this->assertSame('1.000', $this->transferState($transfer)['totals']['transit_qty']);
        $this->assertSame('1.000', $this->transferState($transfer)['totals']['free_qty']);
        $this->assertSame($events, StockEvent::count());
        $this->assertSame('0.000', $this->siteQty($this->site));
    }
}
