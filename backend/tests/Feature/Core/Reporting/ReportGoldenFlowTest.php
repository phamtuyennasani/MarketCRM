<?php

namespace Tests\Feature\Core\Reporting;

use App\Models\Reason;
use App\Models\Sale;
use App\Modules\Inventory\Actions\ChangeStockCondition;
use App\Modules\Inventory\Actions\PostLotCostVersion;
use App\Modules\Inventory\Actions\PostWaste;
use App\Modules\Reporting\Queries\ReportQuery;
use App\Modules\Sales\Actions\PreviewSaleReturn;
use App\Modules\Sales\Actions\ReceiveSaleReturn;
use Illuminate\Support\Facades\Queue;
use Tests\Feature\Core\TransferResolutions\TransferResolutionTestCase;

class ReportGoldenFlowTest extends TransferResolutionTestCase
{
    public function test_golden_hundred_kg_matches_sales_returns_waste_hold_transit_and_source_return_without_double_counting(): void
    {
        Queue::fake();
        $this->transferStock(['100']);
        $this->postSale($this->confirmed($this->input('10')), 'golden-sale-ten');
        $sold = $this->postSale($this->confirmed($this->input('20', '12000')), 'golden-sale-twenty');
        $sale = Sale::query()->findOrFail($sold['document_id']);
        $returnInput = ['site_id' => $this->site->id, 'expected_shift_id' => $this->shift, 'reason' => 'Khách cân trả hai kg',
            'lines' => [['sale_item_id' => $sale->items()->sole()->id, 'qty' => '2', 'disposition' => 'SELLABLE']]];
        $returnInput['preview_token'] = app(PreviewSaleReturn::class)->handle($this->actor, $sale->id, $returnInput)['preview_token'];
        app(ReceiveSaleReturn::class)->handle($this->actor, $sale->id, 'golden-return-two', $returnInput);
        app(PostWaste::class)->handle($this->actor, 'golden-waste-three', ['site_id' => $this->site->id, 'expected_shift_id' => $this->shift,
            'lines' => [['lot_id' => $this->lots[0]->id, 'condition' => 'SELLABLE', 'qty' => '3', 'reason_id' => Reason::factory()->create(['type' => 'WASTE'])->id]]]);
        app(ChangeStockCondition::class)->handle($this->actor, 'golden-hold-ten', ['site_id' => $this->site->id, 'expected_shift_id' => $this->shift,
            'from_condition' => 'SELLABLE', 'to_condition' => 'HOLD', 'reason' => 'Tạm giữ kiểm chất lượng', 'lines' => [['lot_id' => $this->lots[0]->id, 'qty' => '10']]]);
        $transfer = $this->createTransfer();
        $this->dispatchTransfer($transfer);
        $receive = $this->receiptInput($transfer, '19');
        $receive['inspection_completed'] = true;
        $receive['notes'] = 'Đã cân, một kg sẽ trả nguồn';
        $this->receiveTransfer($transfer, $receive);
        $lot = $this->lots[0]->fresh();
        app(PostLotCostVersion::class)->handle($this->actor, $lot->id, 'golden-cost', ['site_id' => $this->site->id,
            'version' => $lot->version, 'unit_cost' => '10000', 'reason' => 'Giá xác nhận sau nhận hàng']);
        $query = app(ReportQuery::class);
        $filters = ['site_ids' => [$this->site->id, $this->destination->id]];
        $report = $query->read($this->actor, 'dashboard', $filters);
        $this->assertSame(2, $report['summary']['orders_count']);
        $this->assertSame('28.000', $report['summary']['net_sold_qty']);
        $this->assertSame('366000', $report['summary']['net_sales_amount']);
        $this->assertSame('280000', $report['summary']['costs']['net_cogs_amount']);
        $this->assertSame('30000', $report['summary']['costs']['waste_cost_amount']);
        $this->assertSame('690000', $report['summary']['costs']['inventory_value_amount']);
        $this->assertSame('86000', $report['summary']['costs']['gross_profit_amount']);
        $this->assertSame('69.000', $report['summary']['stock']['system_stock_qty']);
        $this->assertSame('58.000', $report['summary']['stock']['sellable_qty']);
        $this->assertSame('10.000', $report['summary']['stock']['hold_qty']);
        $this->assertSame('1.000', $report['summary']['stock']['transit_qty']);
        $this->assertSame('49.000', $query->read($this->actor, 'stock', ['site_ids' => [$this->site->id]])['summary']['stock']['system_stock_qty']);
        $pending = $this->reserveReturn($transfer);
        $this->receiveReturn($transfer, $pending);
        $after = $query->read($this->actor, 'stock', $filters);
        $this->assertSame('69.000', $after['summary']['stock']['system_stock_qty']);
        $this->assertSame('0.000', $after['summary']['stock']['transit_qty']);
        $this->assertSame('59.000', $after['summary']['stock']['sellable_qty']);
        $source = array_values(array_filter($after['rows'], fn ($row) => $row['site_id'] === $this->site->id && $row['condition'] === 'SELLABLE'))[0];
        $this->assertSame('1.000', $source['transfer_return_in_qty']);
        $this->assertSame('100.000', $after['summary']['flows']['opening_posted_qty']);
        $this->assertSame('30.000', $after['summary']['flows']['sales_out_qty']);
        $this->assertSame('2.000', $after['summary']['flows']['customer_return_in_qty']);
        $this->assertSame('3.000', $after['summary']['flows']['waste_site_qty']);
        $this->assertSame('10.000', $after['summary']['flows']['condition_in_qty']);
        $this->assertSame('10.000', $after['summary']['flows']['condition_out_qty']);
        $transferReport = $query->read($this->actor, 'transfers', $filters);
        $this->assertSame('20.000', $transferReport['summary']['transfers']['dispatched_qty']);
        $this->assertSame('19.000', $transferReport['summary']['transfers']['accepted_qty']);
        $this->assertSame('1.000', $transferReport['summary']['transfers']['returned_qty']);
        $this->assertSame('0.000', $transferReport['summary']['transfers']['transit_qty']);
        $lot = $this->lots[0]->fresh();
        app(PostLotCostVersion::class)->handle($this->actor, $lot->id, 'golden-cost-v2', ['site_id' => $this->site->id,
            'version' => $lot->version, 'unit_cost' => '12000', 'reason' => 'Nhà cung cấp xác nhận lại giá toàn lô']);
        $restated = $query->read($this->actor, 'dashboard', $filters);
        $this->assertSame('69.000', $restated['summary']['stock']['system_stock_qty']);
        $this->assertSame('366000', $restated['summary']['net_sales_amount']);
        $this->assertSame('336000', $restated['summary']['costs']['net_cogs_amount']);
        $this->assertSame('36000', $restated['summary']['costs']['waste_cost_amount']);
        $this->assertSame('828000', $restated['summary']['costs']['inventory_value_amount']);
        $this->assertSame('30000', $restated['summary']['costs']['gross_profit_amount']);
    }
}
