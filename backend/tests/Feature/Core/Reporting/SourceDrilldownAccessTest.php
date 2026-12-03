<?php

namespace Tests\Feature\Core\Reporting;

use App\Models\Permission;
use App\Models\Reason;
use App\Models\Sale;
use App\Models\StockEvent;
use App\Modules\Inventory\Actions\ChangeStockCondition;
use App\Modules\Inventory\Actions\PostWaste;
use App\Modules\Reporting\Queries\ReportQuery;
use App\Modules\Sales\Actions\PreviewSaleReturn;
use App\Modules\Sales\Actions\ReceiveSaleReturn;
use Tests\Support\AuthenticatesApiDevice;

class SourceDrilldownAccessTest extends ValuationTestCase
{
    use AuthenticatesApiDevice;

    public function test_stock_document_drilldowns_match_endpoint_access_before_and_after_shift_permission_is_revoked(): void
    {
        $this->stock(['20']);
        $reason = Reason::factory()->create(['type' => 'WASTE']);
        $waste = app(PostWaste::class)->handle($this->actor, 'source-manual-waste', [
            'site_id' => $this->site->id, 'expected_shift_id' => $this->shift,
            'lines' => [['lot_id' => $this->lots[0]->id, 'condition' => 'SELLABLE', 'qty' => '1', 'reason_id' => $reason->id]],
        ]);
        $condition = app(ChangeStockCondition::class)->handle($this->actor, 'source-condition-change', [
            'site_id' => $this->site->id, 'expected_shift_id' => $this->shift,
            'from_condition' => 'SELLABLE', 'to_condition' => 'HOLD', 'reason' => 'Kiểm tra tình trạng hàng',
            'lines' => [['lot_id' => $this->lots[0]->id, 'qty' => '1']],
        ]);
        $sale = Sale::query()->findOrFail($this->postSale($this->confirmed($this->input('2')))['document_id']);
        $returnInput = ['site_id' => $this->site->id, 'expected_shift_id' => $this->shift, 'reason' => 'Nhận hàng khách trả bị hỏng',
            'lines' => [['sale_item_id' => $sale->items()->sole()->id, 'qty' => '1', 'disposition' => 'DESTROY', 'waste_reason_id' => $reason->id]]];
        $preview = app(PreviewSaleReturn::class)->handle($this->actor, $sale->id, $returnInput);
        $returned = app(ReceiveSaleReturn::class)->handle($this->actor, $sale->id, 'source-return-waste', [...$returnInput, 'preview_token' => $preview['preview_token']]);
        $count = $this->approveCount($this->saveCount($this->beginCount(), [
            $this->lots[0]->id.'|SELLABLE' => ['actual_qty' => '14', 'new_waste_qty' => '1'],
        ]));
        $this->closeCount($count);
        $countWaste = StockEvent::query()->where('source_document_type', 'STOCK_COUNT_WASTE')->sole();
        $adjustment = StockEvent::query()->where('source_document_type', 'STOCK_COUNT_ADJUSTMENT')->sole();
        $documents = [
            'WASTE_DOCUMENT' => ['id' => $waste['document_id'], 'route' => '/crm/waste/'.$waste['document_id'], 'api' => '/api/v1/waste-documents/'.$waste['document_id']],
            'SALE_RETURN_WASTE' => ['id' => $returned['waste_document_id'], 'route' => '/crm/waste/'.$returned['waste_document_id'], 'api' => '/api/v1/waste-documents/'.$returned['waste_document_id']],
            'STOCK_COUNT_WASTE' => ['id' => $countWaste->source_document_id, 'route' => '/crm/waste/'.$countWaste->source_document_id, 'api' => '/api/v1/waste-documents/'.$countWaste->source_document_id],
            'STOCK_CONDITION_CHANGE' => ['id' => $condition['document_id'], 'route' => '/crm/stock/condition-changes/'.$condition['document_id'], 'api' => '/api/v1/inventory/condition-changes/'.$condition['document_id']],
            'STOCK_COUNT_ADJUSTMENT' => ['id' => $adjustment->source_document_id, 'route' => '/crm/stock-counts/'.$count->id, 'api' => '/api/v1/stock-counts/'.$count->id],
        ];
        $this->authenticateApiDevice($this->actor);
        $before = $this->sourceReferences();
        foreach ($documents as $type => $document) {
            $this->assertArrayHasKey($type, $before);
            $this->assertSame($document['id'], $before[$type]['id']);
            $this->assertTrue($before[$type]['can_view'], $type);
            $this->assertSame($document['route'], $before[$type]['route']);
            $this->getJson($document['api'])->assertOk();
        }

        $this->actor->roles()->firstOrFail()->permissions()->detach(Permission::query()->where('code', 'shifts.view')->sole()->id);
        $after = $this->sourceReferences();
        foreach ($documents as $type => $document) {
            $this->assertArrayHasKey($type, $after);
            $this->assertSame($document['id'], $after[$type]['id']);
            $this->assertFalse($after[$type]['can_view'], $type);
            $this->assertNull($after[$type]['route']);
            $this->getJson($document['api'])->assertForbidden();
        }
    }

    /** @return array<string,array<string,mixed>> */
    private function sourceReferences(): array
    {
        $report = app(ReportQuery::class)->read($this->actor, 'stock', ['site_ids' => [$this->site->id], 'include_costs' => false]);
        $references = [];
        foreach ($report['rows'] as $row) {
            foreach ($row['source_refs'] as $reference) {
                $references[$reference['type']] = $reference;
            }
        }

        return $references;
    }
}
