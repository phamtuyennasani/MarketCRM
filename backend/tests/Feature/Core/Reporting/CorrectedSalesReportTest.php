<?php

namespace Tests\Feature\Core\Reporting;

use App\Models\Reason;
use App\Modules\Inventory\Actions\PostLotCostVersion;
use App\Modules\Reporting\Queries\ReportQuery;
use Illuminate\Support\Facades\Queue;
use Tests\Feature\Core\SaleReturns\SaleReturnTestCase;
use Tests\Support\UsesCommittedTransferDatabase;

class CorrectedSalesReportTest extends SaleReturnTestCase
{
    use UsesCommittedTransferDatabase;

    public function test_ac60_void_is_a_separate_flow_and_removes_the_order_without_counting_a_customer_return(): void
    {
        Queue::fake();
        $this->stock(['10']);
        $sale = $this->sale('10', '15000');
        $this->voidSale($sale);
        $report = app(ReportQuery::class)->read($this->actor, 'dashboard', ['site_ids' => [$this->site->id]]);
        $this->assertSame(0, $report['summary']['orders_count']);
        $this->assertSame('0.000', $report['summary']['sold_qty']);
        $this->assertSame('0.000', $report['summary']['returned_qty']);
        $this->assertSame('0', $report['summary']['net_sales_amount']);
        $this->assertSame('10.000', $report['summary']['stock']['system_stock_qty']);
        $this->assertSame('10.000', $report['summary']['flows']['sales_out_qty']);
        $this->assertSame('10.000', $report['summary']['flows']['sale_void_in_qty']);
        $this->assertSame('0.000', $report['summary']['flows']['customer_return_in_qty']);
    }

    public function test_price_correction_and_mixed_customer_return_reverse_cogs_then_expense_only_the_destroyed_fragment(): void
    {
        Queue::fake();
        $this->stock(['10']);
        $sale = $this->sale('10', '15000');
        $this->reprice($sale, '16000');
        $item = $sale->items()->sole();
        $this->receive($sale, [
            ['sale_item_id' => $item->id, 'qty' => '1', 'disposition' => 'SELLABLE'],
            ['sale_item_id' => $item->id, 'qty' => '1', 'disposition' => 'HOLD'],
            ['sale_item_id' => $item->id, 'qty' => '1', 'disposition' => 'DESTROY', 'waste_reason_id' => Reason::factory()->create(['type' => 'WASTE'])->id],
        ]);
        $lot = $this->lots[0]->fresh();
        app(PostLotCostVersion::class)->handle($this->actor, $lot->id, 'mixed-cost', ['site_id' => $this->site->id,
            'version' => $lot->version, 'unit_cost' => '10000', 'reason' => 'Giá xác nhận']);
        $report = app(ReportQuery::class)->read($this->actor, 'dashboard', ['site_ids' => [$this->site->id]]);
        $this->assertSame(1, $report['summary']['orders_count']);
        $this->assertSame('7.000', $report['summary']['net_sold_qty']);
        $this->assertSame('48000', $report['summary']['return_amount']);
        $this->assertSame('112000', $report['summary']['net_sales_amount']);
        $this->assertSame('70000', $report['summary']['costs']['net_cogs_amount']);
        $this->assertSame('10000', $report['summary']['costs']['waste_cost_amount']);
        $this->assertSame('20000', $report['summary']['costs']['inventory_value_amount']);
        $this->assertSame('42000', $report['summary']['costs']['gross_profit_amount']);
        $this->assertSame('1.000', $report['summary']['stock']['sellable_qty']);
        $this->assertSame('1.000', $report['summary']['stock']['hold_qty']);
    }
}
