<?php

namespace Tests\Feature\Core\TransferResolutions;

use App\Models\Reason;
use App\Models\Shift;
use App\Models\StockEvent;
use App\Models\TransferDiscrepancy;
use App\Models\TransferResolution;
use App\Models\TransferReturnReceipt;
use App\Modules\Inventory\Actions\BeginStockCount;
use App\Modules\Transfers\Actions\CreateTransferReturn;
use App\Modules\Transfers\Actions\PreviewTransferReceipt;
use App\Modules\Transfers\Actions\PreviewTransitWaste;
use App\Modules\Transfers\Actions\ReceiveTransferReturn;
use Illuminate\Validation\ValidationException;

class BoundaryTest extends TransferResolutionTestCase
{
    public function test_reserved_return_quantity_cannot_be_received_normally_or_written_off_as_transit_waste(): void
    {
        $transfer = $this->returnFixture();
        $this->reserveReturn($transfer);
        $transfer->refresh();
        $events = StockEvent::count();
        $this->domain('TRANSFER_FREE_QTY_EXCEEDED', fn () => app(PreviewTransferReceipt::class)->handle($this->actor, $transfer->id,
            $this->receiptInput($transfer, '1', 'normal-cannot-use-reserved')));
        $short = TransferDiscrepancy::sole();
        $reason = Reason::factory()->create(['type' => 'WASTE']);
        $waste = ['version' => $transfer->version, 'expected_shift_id' => $this->shift, 'responsibility_site_id' => $this->site->id,
            'transfer_line_id' => $short->transfer_line_id, 'discrepancy_id' => $short->id, 'qty' => '1', 'reason_id' => $reason->id];
        $this->domain('TRANSFER_FREE_QTY_EXCEEDED', fn () => app(PreviewTransitWaste::class)->handle($this->actor, $transfer->id, $waste));
        $this->assertSame($events, StockEvent::count());
        $this->assertDatabaseCount('transfer_receipts', 1);
        $this->assertDatabaseCount('transfer_return_receipts', 0);
        $this->assertDatabaseCount('transfer_transit_wastes', 0);
        $this->assertSame('1.000', $this->transferState($transfer)['totals']['reserved_qty']);
        $this->assertSame('0.000', $this->transferState($transfer)['totals']['free_qty']);
    }

    public function test_source_counting_blocks_a_new_return_receipt_and_preserves_the_reservation(): void
    {
        $transfer = $this->returnFixture();
        $resolution = $this->reserveReturn($transfer);
        app(BeginStockCount::class)->handle($this->actor, 'source-count-before-return-receipt', ['site_id' => $this->site->id,
            'expected_shift_id' => $this->shift, 'version' => Shift::findOrFail($this->shift)->version]);
        $events = StockEvent::count();
        $this->domain('SHIFT_COUNTING', fn () => $this->receiveReturn($transfer, $resolution));
        $this->assertSame($events, StockEvent::count());
        $this->assertSame(0, TransferReturnReceipt::count());
        $this->assertSame('0.000', $this->siteQty($this->site));
        $this->assertSame('1.000', $this->transferState($transfer)['totals']['reserved_qty']);
    }

    public function test_destination_counting_blocks_creating_a_new_return_reservation(): void
    {
        $transfer = $this->returnFixture();
        app(BeginStockCount::class)->handle($this->actor, 'destination-count-before-return-create', ['site_id' => $this->destination->id,
            'expected_shift_id' => $this->destinationShift, 'version' => Shift::findOrFail($this->destinationShift)->version]);
        $events = StockEvent::count();
        $this->domain('SHIFT_COUNTING', fn () => $this->reserveReturn($transfer));
        $this->assertSame(0, TransferResolution::count());
        $this->assertSame($events, StockEvent::count());
        $this->assertSame('1.000', $this->transferState($transfer)['totals']['free_qty']);
    }

    public function test_old_resolution_version_cannot_receive_another_weighing_after_partial_receipt(): void
    {
        $transfer = $this->returnFixture();
        $resolution = $this->reserveReturn($transfer);
        $this->receiveReturn($transfer, $resolution, '0.4', 'scale-first', 'receive-first');
        $events = StockEvent::count();
        $this->domain('TRANSFER_RESOLUTION_VERSION_CONFLICT', fn () => $this->receiveReturn($transfer, $resolution, '0.1', 'scale-stale', 'receive-stale'));
        $this->assertSame(1, TransferReturnReceipt::count());
        $this->assertSame($events, StockEvent::count());
        $this->assertSame('0.400', $this->siteQty($this->site));
        $this->assertSame('0.600', $this->transferState($transfer)['totals']['reserved_qty']);
        $this->assertDatabaseMissing('request_results', ['request_key' => 'receive-stale']);
    }

    public function test_return_receipt_cannot_exceed_its_own_reservation_or_accept_inexact_quantity_payloads(): void
    {
        $transfer = $this->returnFixture();
        $resolution = $this->reserveReturn($transfer);
        $events = StockEvent::count();
        $this->domain('TRANSFER_RETURN_QTY_EXCEEDED', fn () => $this->receiveReturn($transfer, $resolution, '1.001'));
        foreach ([0.4, '0.4001', '0', '-1', '1e0'] as $index => $invalid) {
            $input = $this->returnReceiptInput($transfer, $resolution);
            $input['qty'] = $invalid;
            try {
                app(ReceiveTransferReturn::class)->handle($this->actor, $transfer->id, $resolution['resolution_id'], 'bad-return-quantity-'.$index, $input);
                $this->fail('Expected strict positive three-decimal quantity validation.');
            } catch (ValidationException) {
                $this->addToAssertionCount(1);
            }
        }
        $this->assertSame(0, TransferReturnReceipt::count());
        $this->assertSame($events, StockEvent::count());
        $this->assertSame('0.000', $this->siteQty($this->site));
        $this->assertSame('1.000', $this->transferState($transfer)['totals']['reserved_qty']);
    }

    public function test_create_rejects_a_forged_reserved_quantity_instead_of_trusting_client_counters(): void
    {
        $transfer = $this->returnFixture();
        $input = $this->returnInput($transfer);
        $input['reserved_qty'] = '100';
        $events = StockEvent::count();
        try {
            app(CreateTransferReturn::class)->handle($this->actor, $transfer->id, 'forged-return-counter', $input);
            $this->fail('Expected the return command input allowlist to reject a server-owned counter.');
        } catch (ValidationException) {
            $this->addToAssertionCount(1);
        }
        $this->assertSame(0, TransferResolution::count());
        $this->assertSame($events, StockEvent::count());
    }
}
