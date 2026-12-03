<?php

namespace Tests\Concurrency\Core\Transfers;

use App\Models\AuditLog;
use App\Models\Reason;
use App\Models\RequestResult;
use App\Models\Sale;
use App\Models\Shift;
use App\Models\StockCount;
use App\Models\StockEvent;
use App\Models\StockLocation;
use App\Models\Transfer;
use App\Models\TransferDiscrepancy;
use App\Models\TransferReceipt;
use App\Models\TransferTransitWaste;
use App\Modules\Transfers\Actions\CompleteTransferInspection;
use App\Modules\Transfers\Actions\PreviewTransitWaste;
use App\Support\Clock\Clock;
use Illuminate\Support\Facades\Artisan;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Core\Transfers\TransferTestCase;

class TransferConcurrencyTest extends TransferTestCase
{
    public static function saleOrders(): array
    {
        return ['sale first' => ['sale_then_dispatch', true], 'dispatch first' => ['dispatch_then_sale', false]];
    }

    #[DataProvider('saleOrders')]
    public function test_ac13_real_sale_and_dispatch_compete_for_the_same_lot_without_overallocation(string $scenario, bool $saleWins): void
    {
        $this->transferStock(['1']);
        $transfer = $this->createTransfer('1');
        $outcomes = $this->race($scenario, $transfer, ['dispatch_input' => $this->confirmedDispatch($transfer),
            'sale_input' => $this->confirmed($this->input('1'))]);
        $this->assertSame($saleWins ? 'POSTED' : 'IN_TRANSIT', $outcomes['a']['result']['status']);
        $this->assertSame($saleWins ? 'TRANSFER_STOCK_INSUFFICIENT' : 'STOCK_CHANGED', $outcomes['b']['error_code']);
        $this->assertSame('0.000', $this->siteQty($this->site));
        $this->assertSame($saleWins ? 1 : 0, Sale::count());
        $this->assertSame($saleWins ? 'DRAFT' : 'IN_TRANSIT', $transfer->fresh()->status);
        $this->assertSame($saleWins ? '0.000' : '1.000', $this->transferState($transfer)['totals']['transit_qty']);
        $this->assertSame(3, StockEvent::count());
        $this->assertSame('0.000', $outcomes['b']['site_read']['source_qty']);
        $this->assertKeys($scenario, $outcomes);
    }

    public function test_two_receipts_cannot_consume_the_same_free_transit_even_with_different_request_keys(): void
    {
        $this->transferStock();
        $transfer = $this->createTransfer();
        $this->dispatchTransfer($transfer);
        $outcomes = $this->race('two_receipts', $transfer, ['receipt_input' => $this->confirmedReceipt($transfer, $this->receiptInput($transfer, '12'))]);
        $this->assertSame('POSTED', $outcomes['a']['result']['status']);
        $this->assertSame('TRANSFER_VERSION_CONFLICT', $outcomes['b']['error_code']);
        $this->assertSame('12.000', $this->siteQty($this->destination));
        $this->assertSame('8.000', $this->transferState($transfer)['totals']['transit_qty']);
        $this->assertSame(1, TransferReceipt::count());
        $this->assertSame(1, $outcomes['b']['site_read']['receipts']);
        $this->assertKeys('two_receipts', $outcomes);
    }

    public static function wasteOrders(): array
    {
        return ['receive first' => ['receipt_then_waste', true], 'waste first' => ['waste_then_receipt', false]];
    }

    #[DataProvider('wasteOrders')]
    public function test_ac26_receipt_and_waste_at_opposite_endpoints_cannot_both_consume_the_same_transit(string $scenario, bool $receiptWins): void
    {
        $this->transferStock();
        $transfer = $this->createTransfer();
        $this->dispatchTransfer($transfer);
        $inputs = $this->competingInputs($transfer);
        $outcomes = $this->race($scenario, $transfer, $inputs);
        $this->assertSame('POSTED', $outcomes['a']['result']['status']);
        $this->assertSame('TRANSFER_VERSION_CONFLICT', $outcomes['b']['error_code']);
        $this->assertSame($receiptWins ? '20.000' : '0.000', $this->siteQty($this->destination));
        $this->assertSame('0.000', $this->transferState($transfer)['totals']['transit_qty']);
        $this->assertSame($receiptWins ? 1 : 0, TransferReceipt::count());
        $this->assertSame($receiptWins ? 0 : 1, TransferTransitWaste::count());
        $this->assertSame('RESOLVED', TransferDiscrepancy::sole()->status);
        $this->assertKeys($scenario, $outcomes);
    }

    public static function countOrders(): array
    {
        return ['receive first' => ['receipt_then_begin', true], 'count first' => ['begin_then_receipt', false]];
    }

    #[DataProvider('countOrders')]
    public function test_receiving_and_destination_counting_have_one_consistent_cutoff(string $scenario, bool $receiptWins): void
    {
        $this->transferStock();
        $transfer = $this->createTransfer();
        $this->dispatchTransfer($transfer);
        $outcomes = $this->race($scenario, $transfer, ['receipt_input' => $this->confirmedReceipt($transfer, $this->receiptInput($transfer)),
            'begin_input' => ['site_id' => $this->destination->id, 'expected_shift_id' => $this->destinationShift,
                'version' => Shift::findOrFail($this->destinationShift)->version]]);
        $this->assertSame('COUNTING', Shift::findOrFail($this->destinationShift)->status);
        $this->assertSame($receiptWins ? '20.000' : '0.000', StockCount::sole()->cutoff_total_qty);
        $this->assertSame($receiptWins ? '20.000' : '0.000', $this->siteQty($this->destination));
        $this->assertSame($receiptWins ? '0.000' : '20.000', $this->transferState($transfer)['totals']['transit_qty']);
        if ($receiptWins) {
            $this->assertSame('POSTED', $outcomes['a']['result']['status']);
            $this->assertSame('DRAFT', $outcomes['b']['result']['status']);
        } else {
            $this->assertSame('DRAFT', $outcomes['a']['result']['status']);
            $this->assertSame('SHIFT_COUNTING', $outcomes['b']['error_code']);
        }
        $this->assertKeys($scenario, $outcomes);
    }

    public function test_opposite_request_claim_foreign_keys_retry_whole_commands_without_duplicate_ledger(): void
    {
        $this->transferStock();
        $transfer = $this->createTransfer();
        $this->dispatchTransfer($transfer);
        $outcomes = $this->race('opposite_claims', $transfer, $this->competingInputs($transfer));
        $success = array_filter($outcomes, fn (array $result): bool => isset($result['result']));
        $failure = array_filter($outcomes, fn (array $result): bool => isset($result['error_code']));
        $this->assertCount(1, $success);
        $this->assertCount(1, $failure);
        $this->assertSame('TRANSFER_VERSION_CONFLICT', array_values($failure)[0]['error_code']);
        $this->assertGreaterThanOrEqual(3, array_sum(array_column($outcomes, 'request_claim_attempts')));
        $this->assertSame(1, TransferReceipt::count() + TransferTransitWaste::count());
        $this->assertSame('0.000', $this->transferState($transfer)['totals']['transit_qty']);
        $this->assertKeys('opposite_claims', $outcomes);
    }

    private function competingInputs(Transfer $transfer): array
    {
        app(CompleteTransferInspection::class)->handle($this->actor, $transfer->id, 'race-inspection', ['version' => $transfer->version,
            'expected_shift_id' => $this->destinationShift, 'reason' => 'Đã kiểm xong, chưa tìm thấy hàng để nhận']);
        $transfer->refresh();
        $short = TransferDiscrepancy::sole();
        $reason = Reason::factory()->create(['type' => 'WASTE']);
        $waste = ['version' => $transfer->version, 'responsibility_site_id' => $this->site->id, 'expected_shift_id' => $this->shift,
            'transfer_line_id' => $short->transfer_line_id, 'discrepancy_id' => $short->id, 'qty' => '20', 'reason_id' => $reason->id];

        return ['receipt_input' => $this->confirmedReceipt($transfer, $this->receiptInput($transfer)),
            'waste_input' => [...$waste, 'preview_token' => app(PreviewTransitWaste::class)->handle($this->actor, $transfer->id, $waste)['preview_token']]];
    }

    private function race(string $scenario, Transfer $transfer, array $inputs): array
    {
        $outcomes = (new TransferProcessHarness)->run($scenario, ['actor_id' => $this->actor->id, 'transfer_id' => $transfer->id,
            'watched_shift_id' => str_contains($scenario, 'begin') ? $this->destinationShift : $this->shift,
            'source_location_id' => StockLocation::where('type', 'SITE')->where('site_id', $this->site->id)->sole()->id,
            'destination_location_id' => StockLocation::where('type', 'SITE')->where('site_id', $this->destination->id)->sole()->id,
            ...$inputs]);
        $this->assertNotSame($outcomes['a']['process_id'], $outcomes['b']['process_id']);
        $this->assertNotSame($outcomes['a']['connection_id'], $outcomes['b']['connection_id']);
        if ($scenario !== 'opposite_claims') {
            $this->assertSame($outcomes['b']['connection_id'], $outcomes['a']['contention']['connection_id']);
            $this->assertContains($outcomes['a']['contention']['wait_kind'], ['site-foreign-key', 'site-select']);
            $this->assertStringContainsString('for update', $outcomes['a']['initial']['sql']);
            $this->assertStringContainsString('for update', $outcomes['b']['site_read']['sql']);
        }
        foreach ($outcomes as $outcome) {
            $this->assertSame(config('crm.schema_profile'), $outcome['schema_profile']);
            $this->assertSame(app(Clock::class)->now()->format('Y-m-d\\TH:i:s.uP'), $outcome['clock_now']);
            $this->assertSame('READ-COMMITTED', $outcome['isolation']);
            $this->assertSame(0, $outcome['transaction_level']);
        }

        return $outcomes;
    }

    private function assertKeys(string $scenario, array $outcomes): void
    {
        foreach ($outcomes as $role => $outcome) {
            $key = 'race-transfer-'.$scenario.'-'.$role;
            $committed = isset($outcome['result']);
            $this->assertSame($committed ? 1 : 0, RequestResult::where('request_key', $key)->count());
            $this->assertSame($committed ? 2 : 0, AuditLog::where('request_key', $key)->count());
        }
        $this->assertSame(0, Artisan::call('crm:reconcile-inventory'));
        $this->assertStringContainsString('Kho khớp sổ', Artisan::output());
    }
}
