<?php

namespace Tests\Concurrency\Core\TransferResolutions;

use App\Models\AuditLog;
use App\Models\Reason;
use App\Models\RequestResult;
use App\Models\StockEvent;
use App\Models\StockLocation;
use App\Models\Transfer;
use App\Models\TransferDiscrepancy;
use App\Models\TransferResolution;
use App\Models\TransferReturnClosure;
use App\Models\TransferReturnReceipt;
use App\Models\TransferTransitWaste;
use App\Modules\Transfers\Actions\ConfirmTransferReturnRemainder;
use App\Modules\Transfers\Actions\PreviewTransitWaste;
use App\Support\Clock\Clock;
use Illuminate\Support\Facades\Artisan;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Core\TransferResolutions\TransferResolutionTestCase;

class TransferReturnConcurrencyTest extends TransferResolutionTestCase
{
    public static function createReceiptOrders(): array
    {
        return ['reserve first' => ['create_then_normal', true], 'normal receipt first' => ['normal_then_create', false]];
    }

    #[DataProvider('createReceiptOrders')]
    public function test_return_reservation_and_normal_receipt_compete_for_the_same_last_kg(string $scenario, bool $reservationWins): void
    {
        $transfer = $this->returnFixture();
        $before = StockEvent::count();
        $outcomes = $this->race($scenario, $transfer, [
            'create_input' => $this->returnInput($transfer),
            'normal_input' => $this->confirmedReceipt($transfer, $this->receiptInput($transfer, '1', 'normal-final-kg')),
        ]);

        $this->assertSame($reservationWins ? 'PENDING_RECEIPT' : 'POSTED', $outcomes['a']['result']['status']);
        $this->assertSame('TRANSFER_VERSION_CONFLICT', $outcomes['b']['error_code']);
        $this->assertSame($reservationWins ? 1 : 0, TransferResolution::count());
        $this->assertSame($reservationWins ? '19.000' : '20.000', $this->siteQty($this->destination));
        $this->assertSame('0.000', $this->siteQty($this->site));
        $state = $this->transferState($transfer)['totals'];
        $this->assertSame($reservationWins ? '1.000' : '0.000', $state['reserved_qty']);
        $this->assertSame($reservationWins ? '1.000' : '0.000', $state['transit_qty']);
        $this->assertSame('0.000', $state['free_qty']);
        $this->assertSame($before + ($reservationWins ? 0 : 1), StockEvent::count());
        $this->assertCommandsAndLedger($scenario, $outcomes);
    }

    public function test_two_distinct_return_codes_cannot_both_reserve_the_same_kg(): void
    {
        $transfer = $this->returnFixture();
        $events = StockEvent::count();
        $scenario = 'two_creates';
        $outcomes = $this->race($scenario, $transfer, ['create_input' => $this->returnInput($transfer)]);

        $this->assertSame('PENDING_RECEIPT', $outcomes['a']['result']['status']);
        $this->assertSame('TRANSFER_VERSION_CONFLICT', $outcomes['b']['error_code']);
        $this->assertSame(1, TransferResolution::count());
        $this->assertSame('RETURN-ONE-a', TransferResolution::sole()->code);
        $this->assertSame('1.000', $this->transferState($transfer)['totals']['reserved_qty']);
        $this->assertSame('0.000', $this->transferState($transfer)['totals']['free_qty']);
        $this->assertSame($events, StockEvent::count());
        $this->assertCommandsAndLedger($scenario, $outcomes);
    }

    public static function createWasteOrders(): array
    {
        return ['reserve before waste' => ['create_then_waste', true], 'waste before reserve' => ['waste_then_create', false]];
    }

    #[DataProvider('createWasteOrders')]
    public function test_ac64_return_reservation_and_transit_waste_compete_for_the_same_last_kg(string $scenario, bool $reservationWins): void
    {
        $transfer = $this->returnFixture();
        $short = TransferDiscrepancy::query()->where('transfer_id', $transfer->id)->where('type', 'SHORT')->sole();
        $reason = Reason::factory()->create(['type' => 'WASTE']);
        $waste = ['version' => $transfer->version, 'responsibility_site_id' => $this->destination->id,
            'expected_shift_id' => $this->destinationShift, 'transfer_line_id' => $short->transfer_line_id,
            'discrepancy_id' => $short->id, 'qty' => '1', 'reason_id' => $reason->id];
        $waste['preview_token'] = app(PreviewTransitWaste::class)->handle($this->actor, $transfer->id, $waste)['preview_token'];
        $before = StockEvent::count();
        $outcomes = $this->race($scenario, $transfer, ['create_input' => $this->returnInput($transfer), 'waste_input' => $waste]);

        $this->assertSame($reservationWins ? 'PENDING_RECEIPT' : 'POSTED', $outcomes['a']['result']['status']);
        $this->assertSame('TRANSFER_VERSION_CONFLICT', $outcomes['b']['error_code']);
        $this->assertSame($reservationWins ? 1 : 0, TransferResolution::count());
        $this->assertSame($reservationWins ? 0 : 1, TransferTransitWaste::count());
        $state = $this->transferState($transfer)['totals'];
        $this->assertSame($reservationWins ? '1.000' : '0.000', $state['transit_qty']);
        $this->assertSame($reservationWins ? '1.000' : '0.000', $state['reserved_qty']);
        $this->assertSame($reservationWins ? '0.000' : '1.000', $state['transit_waste_qty']);
        $this->assertSame('0.000', $state['free_qty']);
        $this->assertSame('0.000', $this->siteQty($this->site));
        $this->assertSame('19.000', $this->siteQty($this->destination));
        $this->assertSame($reservationWins ? 'OPEN' : 'RESOLVED', $short->fresh()->status);
        $this->assertSame($before + ($reservationWins ? 0 : 1), StockEvent::count());
        $this->assertCommandsAndLedger($scenario, $outcomes);
    }

    public function test_two_distinct_weighings_cannot_receive_the_same_reserved_kg_twice(): void
    {
        $transfer = $this->returnFixture();
        $resolution = $this->reserveReturn($transfer);
        $events = StockEvent::count();
        $scenario = 'two_return_receipts';
        $outcomes = $this->race($scenario, $transfer, ['resolution_id' => $resolution['resolution_id'],
            'return_input' => $this->returnReceiptInput($transfer, $resolution)]);

        $this->assertSame('RECEIVED', $outcomes['a']['result']['status']);
        $this->assertSame('TRANSFER_VERSION_CONFLICT', $outcomes['b']['error_code']);
        $this->assertSame(1, TransferReturnReceipt::count());
        $this->assertSame('return-weighing-a', TransferReturnReceipt::sole()->receipt_ref);
        $this->assertSame('1.000', $this->siteQty($this->site));
        $this->assertSame('19.000', $this->siteQty($this->destination));
        $this->assertSame('0.000', $this->transferState($transfer)['totals']['transit_qty']);
        $this->assertSame('0.000', $this->transferState($transfer)['totals']['reserved_qty']);
        $this->assertSame($events + 1, StockEvent::count());
        $this->assertReturnMovement($outcomes['a']['result']['stock_event_id'], '1.000');
        $this->assertCommandsAndLedger($scenario, $outcomes);
    }

    public static function receiveCloseOrders(): array
    {
        return ['source receives first' => ['return_then_close', true], 'destination closes first' => ['close_then_return', false]];
    }

    #[DataProvider('receiveCloseOrders')]
    public function test_source_receipt_and_remainder_close_cannot_both_consume_the_same_reservation(string $scenario, bool $receiptWins): void
    {
        $transfer = $this->returnFixture();
        $resolution = $this->reserveReturn($transfer);
        $confirmation = app(ConfirmTransferReturnRemainder::class)->handle($this->actor, $transfer->id,
            $resolution['resolution_id'], 'race-remainder-confirm', $this->confirmationInput($transfer, $resolution));
        $before = StockEvent::count();
        $outcomes = $this->race($scenario, $transfer, ['resolution_id' => $resolution['resolution_id'],
            'return_input' => $this->returnReceiptInput($transfer, $resolution),
            'close_input' => $this->closeRemainderInput($transfer, $resolution, $confirmation['document_id'])]);

        $this->assertSame($receiptWins ? 'RECEIVED' : 'CANCELLED', $outcomes['a']['result']['status']);
        $this->assertSame('TRANSFER_VERSION_CONFLICT', $outcomes['b']['error_code']);
        $this->assertSame($receiptWins ? 1 : 0, TransferReturnReceipt::count());
        $this->assertSame($receiptWins ? 0 : 1, TransferReturnClosure::count());
        $this->assertSame($receiptWins ? '1.000' : '0.000', $this->siteQty($this->site));
        $this->assertSame('19.000', $this->siteQty($this->destination));
        $this->assertSame('0.000', $this->transferState($transfer)['totals']['reserved_qty']);
        $this->assertSame($receiptWins ? '0.000' : '1.000', $this->transferState($transfer)['totals']['transit_qty']);
        $this->assertSame($receiptWins ? '0.000' : '1.000', $this->transferState($transfer)['totals']['free_qty']);
        $this->assertSame($receiptWins ? '1.000' : '0.000', $this->transferState($transfer)['totals']['returned_qty']);
        $this->assertSame($receiptWins ? '0.000' : '1.000', $this->transferState($transfer)['totals']['return_released_qty']);
        $this->assertSame($before + ($receiptWins ? 1 : 0), StockEvent::count());
        $this->assertCommandsAndLedger($scenario, $outcomes);
    }

    /** @param array<string, mixed> $inputs
     * @return array<string, mixed>
     */
    private function race(string $scenario, Transfer $transfer, array $inputs): array
    {
        $outcomes = (new TransferReturnProcessHarness)->run($scenario, ['actor_id' => $this->actor->id,
            'transfer_id' => $transfer->id, 'watched_shift_id' => $this->shift,
            'source_location_id' => StockLocation::where('type', 'SITE')->where('site_id', $this->site->id)->sole()->id,
            'destination_location_id' => StockLocation::where('type', 'SITE')->where('site_id', $this->destination->id)->sole()->id,
            ...$inputs]);
        $this->assertNotSame($outcomes['a']['process_id'], $outcomes['b']['process_id']);
        $this->assertNotSame($outcomes['a']['connection_id'], $outcomes['b']['connection_id']);
        $this->assertSame($outcomes['b']['connection_id'], $outcomes['a']['contention']['connection_id']);
        $this->assertContains($outcomes['a']['contention']['wait_kind'], ['site-foreign-key', 'site-select']);
        $this->assertStringContainsString('for update', $outcomes['a']['initial']['sql']);
        $this->assertStringContainsString('for update', $outcomes['b']['site_read']['sql']);
        foreach ($outcomes as $outcome) {
            $this->assertSame(config('crm.schema_profile'), $outcome['schema_profile']);
            $this->assertSame(app(Clock::class)->now()->format('Y-m-d\TH:i:s.uP'), $outcome['clock_now']);
            $this->assertSame('READ-COMMITTED', $outcome['isolation']);
            $this->assertSame(0, $outcome['transaction_level']);
        }

        return $outcomes;
    }

    /** @param array<string, mixed> $outcomes */
    private function assertCommandsAndLedger(string $scenario, array $outcomes): void
    {
        foreach ($outcomes as $role => $outcome) {
            $key = 'race-return-'.$scenario.'-'.$role;
            $committed = isset($outcome['result']);
            $this->assertSame($committed ? 1 : 0, RequestResult::where('request_key', $key)->count());
            $this->assertSame($committed ? 2 : 0, AuditLog::where('request_key', $key)->count());
        }
        $this->assertSame(0, Artisan::call('crm:reconcile-inventory'));
        $this->assertStringContainsString('Kho khớp sổ', Artisan::output());
    }
}
