<?php

namespace Tests\Concurrency\Core\Reporting;

use App\Models\StockBalance;
use App\Models\StockMovement;
use App\Modules\Reporting\Queries\ReportQuery;
use Tests\Feature\Core\Sales\SalesTestCase;

class ReportSnapshotConcurrencyTest extends SalesTestCase
{
    public function test_one_report_keeps_its_snapshot_across_a_two_lot_adjustment_and_the_next_report_sees_the_complete_document(): void
    {
        $this->stock(['20', '30']);
        $movementsBefore = StockMovement::count();
        $lines = [];
        foreach ($this->lots as $index => $lot) {
            $balance = StockBalance::query()->where('lot_id', $lot->id)->sole();
            $lines[] = [
                'lot_id' => $lot->id, 'condition' => 'SELLABLE', 'qty_delta' => $index === 0 ? '-5' : '5',
                'expected_qty_before' => $balance->qty, 'expected_balance_version' => $balance->version,
                'source_basis' => 'Đối chiếu lại chứng từ phân bổ cân trong cùng sạp.',
            ];
        }
        $outcomes = (new ReportSnapshotProcessHarness)->run([
            'scenario' => 'admin_adjustment', 'actor_id' => $this->actor->id, 'site_ids' => [$this->site->id],
            'input' => ['site_id' => $this->site->id, 'reason_text' => 'Sửa phân bổ cân theo lô',
                'notes' => 'Hai dòng được ghi nhận trong một chứng từ tại cùng sạp.', 'lines' => $lines],
        ]);
        $this->assertNotSame($outcomes['reader']['pid'], $outcomes['writer']['pid']);
        $this->assertNotSame($outcomes['reader']['connection_id'], $outcomes['writer']['connection_id']);
        $this->assertNotSame($outcomes['reader']['captured']['connection_id'], $outcomes['writer']['connection_id']);
        $this->assertSame(1, $outcomes['reader']['captured']['transaction_level']);
        $this->assertSame(0, $outcomes['reader']['report_transaction_level_after']);
        foreach ($outcomes as $outcome) {
            $this->assertSame('READ-COMMITTED', $outcome['write_isolation']);
            $this->assertSame(0, $outcome['transaction_level_after']);
        }
        $this->assertSame('50.000', $outcomes['reader']['summary']['stock']['system_stock_qty']);
        $old = array_column($outcomes['reader']['rows'], null, 'key');
        foreach ($old as $row) {
            $this->assertSame($row['lot']['id'] === $this->lots[0]->id ? '20.000' : '30.000', $row['closing_qty']);
            $this->assertNotContains('ADMIN_STOCK_ADJUSTMENT', array_column($row['source_refs'], 'type'));
        }
        $fresh = app(ReportQuery::class)->read($this->actor, 'stock', ['site_ids' => [$this->site->id], 'include_costs' => false]);
        $this->assertSame('50.000', $fresh['summary']['stock']['system_stock_qty']);
        $this->assertCount(2, $fresh['rows']);
        foreach ($fresh['rows'] as $row) {
            $this->assertSame($row['lot']['id'] === $this->lots[0]->id ? '15.000' : '35.000', $row['closing_qty']);
            $refs = array_values(array_filter($row['source_refs'], fn (array $ref): bool => $ref['type'] === 'ADMIN_STOCK_ADJUSTMENT'));
            $this->assertCount(1, $refs);
            $this->assertSame($outcomes['writer']['document_id'], $refs[0]['id']);
        }
        $this->assertSame($movementsBefore + 2, StockMovement::count());
        $this->artisan('crm:reconcile-inventory')->assertExitCode(0);
    }
}
