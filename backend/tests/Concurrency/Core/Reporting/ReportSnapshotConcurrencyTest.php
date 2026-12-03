<?php

namespace Tests\Concurrency\Core\Reporting;

use App\Models\StockMovement;
use App\Modules\Reporting\Queries\ReportQuery;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Core\Transfers\TransferTestCase;

class ReportSnapshotConcurrencyTest extends TransferTestCase
{
    /** @return array<string,array{string}> */
    public static function transferOperations(): array
    {
        return ['dispatch pair' => ['dispatch'], 'receive pair' => ['receive']];
    }

    #[DataProvider('transferOperations')]
    public function test_one_report_keeps_the_old_snapshot_across_a_real_transfer_commit_and_the_next_report_sees_the_complete_pair(string $scenario): void
    {
        $this->transferStock();
        $transfer = $this->createTransfer();
        if ($scenario === 'receive') {
            $this->dispatchTransfer($transfer);
        }
        $input = $scenario === 'dispatch' ? $this->confirmedDispatch($transfer)
            : $this->confirmedReceipt($transfer, $this->receiptInput($transfer, '12'));
        $movementsBefore = StockMovement::count();
        $sites = [$this->site->id, $this->destination->id];
        $outcomes = (new ReportSnapshotProcessHarness)->run(['scenario' => $scenario, 'actor_id' => $this->actor->id,
            'transfer_id' => $transfer->id, 'site_ids' => $sites, 'input' => $input]);
        $this->assertNotSame($outcomes['reader']['pid'], $outcomes['writer']['pid']);
        $this->assertNotSame($outcomes['reader']['connection_id'], $outcomes['writer']['connection_id']);
        $this->assertNotSame($outcomes['reader']['captured']['connection_id'], $outcomes['writer']['connection_id']);
        $this->assertSame(1, $outcomes['reader']['captured']['transaction_level']);
        $this->assertSame(0, $outcomes['reader']['report_transaction_level_after']);
        foreach ($outcomes as $outcome) {
            $this->assertSame(config('crm.schema_profile'), $outcome['schema_profile']);
            $this->assertSame('READ-COMMITTED', $outcome['write_isolation']);
            $this->assertSame(0, $outcome['transaction_level_after']);
        }
        $old = $outcomes['reader']['summary'];
        $this->assertSame('20.000', $old['stock']['system_stock_qty']);
        $this->assertSame($scenario === 'dispatch' ? '20.000' : '0.000', $old['stock']['sellable_qty']);
        $this->assertSame($scenario === 'dispatch' ? '0.000' : '20.000', $old['stock']['transit_qty']);
        $this->assertSame($scenario === 'dispatch' ? 0 : 1, $old['transfers']['transfers_count']);
        $this->assertSame('0.000', $old['transfers']['accepted_qty']);
        $this->assertSame($scenario === 'dispatch' ? '0.000' : '20.000', $old['transfers']['dispatched_qty']);
        $fresh = app(ReportQuery::class)->read($this->actor, 'transfers', ['site_ids' => $sites, 'include_costs' => false]);
        $this->assertSame('20.000', $fresh['summary']['stock']['system_stock_qty']);
        $this->assertSame($scenario === 'dispatch' ? '0.000' : '12.000', $fresh['summary']['stock']['sellable_qty']);
        $this->assertSame($scenario === 'dispatch' ? '20.000' : '8.000', $fresh['summary']['stock']['transit_qty']);
        $this->assertSame(1, $fresh['summary']['transfers']['transfers_count']);
        $this->assertSame('20.000', $fresh['summary']['transfers']['dispatched_qty']);
        $this->assertSame($scenario === 'dispatch' ? '0.000' : '12.000', $fresh['summary']['transfers']['accepted_qty']);
        $this->assertSame($scenario === 'dispatch' ? '20.000' : '8.000', $fresh['summary']['transfers']['transit_qty']);
        $this->assertSame($movementsBefore + 2, StockMovement::count());
        $this->artisan('crm:reconcile-inventory')->assertExitCode(0);
    }
}
