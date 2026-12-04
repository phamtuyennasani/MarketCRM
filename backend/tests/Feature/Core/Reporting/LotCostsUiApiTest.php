<?php

namespace Tests\Feature\Core\Reporting;

use App\Models\Permission;
use Tests\Support\AuthenticatesApiDevice;

class LotCostsUiApiTest extends ValuationTestCase
{
    use AuthenticatesApiDevice;

    public function test_bulk_has_independent_results_and_replays_successful_rows_without_duplicate_costs(): void
    {
        $this->stock(['1', '2']);
        $this->authenticateApiDevice($this->actor);
        $rows = [
            ['lot_id' => $this->lots[0]->id, 'version' => 1, 'unit_cost' => '0', 'reason' => 'Được tặng', 'request_key' => 'bulk-first'],
            ['lot_id' => $this->lots[1]->id, 'version' => 1, 'unit_cost' => null, 'reason' => 'Chưa có giá', 'request_key' => 'bulk-second'],
        ];
        $input = ['site_id' => $this->site->id, 'rows' => $rows];
        $this->postJson('/api/v1/lot-costs/bulk', $input)->assertOk()->assertJsonPath('data.0.status', 200)
            ->assertJsonPath('data.0.result.unit_cost', '0.0000')->assertJsonPath('data.1.status', 422);
        $this->postJson('/api/v1/lot-costs/bulk', $input)->assertOk()->assertJsonPath('data.0.status', 200)->assertJsonPath('data.1.status', 422);
        $this->assertDatabaseCount('lot_cost_versions', 1);
        $this->postJson('/api/v1/lot-costs/bulk', [...$input, 'effective_at' => '2020-01-01'])->assertUnprocessable();
        $this->getJson('/api/v1/lot-costs?site_id='.$this->site->id)->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $this->lots[1]->id)
            ->assertJsonPath('data.0.received_qty', '2.000')->assertJsonPath('data.0.stock_qty', '2.000')->assertJsonPath('data.0.sold_qty', '0.000');
        $this->getJson('/api/v1/lots/'.$this->lots[0]->id.'/costs?site_id='.$this->site->id)->assertOk()->assertJsonPath('data.history.0.unit_cost', '0.0000')
            ->assertJsonPath('data.history.0.recorded_at', '2026-12-02T10:00:00.123456Z');
    }

    public function test_cost_list_metrics_and_supplier_filters_cannot_bypass_stock_or_supplier_rights(): void
    {
        $this->stock(['2']);
        $this->postSale($this->confirmed($this->input('2')));
        $this->authenticateApiDevice($this->actor);
        $url = '/api/v1/lot-costs?site_id='.$this->site->id;
        $this->getJson($url)->assertOk()->assertJsonPath('data.0.stock_qty', '0.000')->assertJsonPath('data.0.sold_qty', '2.000');
        $this->actor->roles()->sole()->permissions()->detach(Permission::query()->whereIn('code', ['stock.view', 'suppliers.view'])->pluck('id'));
        $this->getJson($url)->assertOk()->assertJsonMissingPath('data.0.stock_qty')->assertJsonMissingPath('data.0.supplier');
        $this->getJson($url.'&supplier_id='.fake()->uuid())->assertForbidden();
        $this->getJson($url.'&from_date=2026-12-05&to_date=2026-12-04')->assertUnprocessable();
    }
}
