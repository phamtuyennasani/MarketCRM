<?php

namespace Tests\Feature\Core\Reporting;

use App\Livewire\Reports\LotCosts;
use App\Livewire\Reports\ReportPage;
use App\Models\Lot;
use App\Models\LotCostVersion;
use App\Models\Permission;
use App\Models\ReportExport;
use App\Models\Site;
use App\Modules\Inventory\Actions\PostLotCostVersion;
use App\Modules\Inventory\Actions\PostOpeningBalance;
use App\Modules\Inventory\Actions\SaveOpeningBalance;
use App\Modules\Reporting\Services\ReportExportService;
use App\Support\Clock\Clock;
use DateTimeImmutable;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\Support\AuthenticatesApiDevice;
use Tests\Unit\Shared\FrozenClock;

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

    public function test_review_freezes_keys_without_writing_then_commit_uses_the_reviewed_values(): void
    {
        $this->stock(['2']);
        $this->actingAs($this->actor)->withSession(['crm.site_id' => $this->site->id]);
        $id = $this->lots[0]->id;
        $component = Livewire::test(LotCosts::class)->set('prices.'.$id.'.unit_cost', '0')
            ->set('prices.'.$id.'.reason', 'Nhà cung cấp tặng')->call('reviewPrices')->assertHasNoErrors()->assertSee('Kiểm tra lần cuối');
        $intent = $component->get('intents.'.$id);
        $this->assertNotEmpty($intent['request_key']);
        $this->assertDatabaseCount('lot_cost_versions', 0);
        $component->set('prices.'.$id.'.unit_cost', '999')->call('savePrices')->assertHasNoErrors();
        $this->assertSame('0.0000', LotCostVersion::query()->sole()->unit_cost);
        $component->assertSet('intents', [])->assertSee('Đã lưu giá');
    }

    public function test_lost_commit_response_replays_frozen_intent_even_after_site_context_changes(): void
    {
        $this->stock(['2']);
        $this->actingAs($this->actor)->withSession(['crm.site_id' => $this->site->id]);
        $id = $this->lots[0]->id;
        $component = Livewire::test(LotCosts::class)->set('prices.'.$id.'.unit_cost', '12345')
            ->set('prices.'.$id.'.reason', 'Giá xác nhận')->call('reviewPrices');
        $intent = $component->get('intents.'.$id);
        app(PostLotCostVersion::class)->handle($this->actor, $id, $intent['request_key'], $intent['input']);
        session(['crm.site_id' => Site::factory()->create()->id]);
        $component->call('savePrices')->assertSet('intents', [])->assertSee('Đã lưu giá');
        $this->assertDatabaseCount('lot_cost_versions', 1);
    }

    public function test_uncommitted_intent_keeps_its_key_after_site_change_without_posting_at_a_different_site(): void
    {
        $this->stock(['2']);
        $this->actingAs($this->actor)->withSession(['crm.site_id' => $this->site->id]);
        $id = $this->lots[0]->id;
        $component = Livewire::test(LotCosts::class)->set('prices.'.$id.'.unit_cost', '12345')
            ->set('prices.'.$id.'.reason', 'Giá xác nhận')->call('reviewPrices');
        $intents = $component->get('intents');
        session(['crm.site_id' => Site::factory()->create()->id]);
        $component->call('savePrices')->assertSet('intents', $intents)->assertSee('Chưa có kết quả xác định');
        $this->assertDatabaseCount('lot_cost_versions', 0);
    }

    public function test_stale_lot_version_requires_explicit_refresh_without_overwriting_the_new_price(): void
    {
        $this->stock(['2']);
        $this->actingAs($this->actor)->withSession(['crm.site_id' => $this->site->id]);
        $id = $this->lots[0]->id;
        $component = Livewire::test(LotCosts::class)->set('prices.'.$id.'.unit_cost', '10000')->set('prices.'.$id.'.reason', 'Giá đang nhập');
        $this->postCost('12000');
        $component->set('status', 'ALL')->call('reviewPrices')->assertSet('intents', [])->assertSee('Lô đã thay đổi');
        $this->assertSame('12000.0000', LotCostVersion::query()->sole()->unit_cost);
        $component->call('refreshVersions')->call('reviewPrices')->call('savePrices');
        $this->assertSame('10000.0000', LotCostVersion::query()->orderByDesc('version')->firstOrFail()->unit_cost);
    }

    public function test_report_export_review_retains_key_before_write_and_recovers_lost_response(): void
    {
        $this->stock(['2']);
        Storage::fake('local');
        $this->actingAs($this->actor)->withSession(['crm.site_id' => $this->site->id]);
        $component = Livewire::test(ReportPage::class, ['kind' => 'stock'])->call('prepareExport')->assertHasNoErrors();
        $this->assertDatabaseCount('report_exports', 0);
        $input = $component->get('exportInput');
        $key = $component->get('exportKey');
        $metadata = app(ReportExportService::class)->create($this->actor, 'stock', $key, $input);
        $component->call('exportCsv')->assertHasNoErrors()->assertSet('exportId', $metadata['export_id']);
        $this->assertSame(1, ReportExport::query()->count());
    }

    public function test_crm_local_cost_cutoff_selects_the_matching_version_and_leaves_sales_totals_unchanged(): void
    {
        $this->stock(['2']);
        $this->postSale($this->confirmed($this->input('2')));
        $this->postCost('10000');
        app()->instance(Clock::class, new FrozenClock(new DateTimeImmutable('2026-12-02T10:01:00Z')));
        $this->postCost('12000', 'crm-price-v2');
        app()->instance(Clock::class, new FrozenClock(new DateTimeImmutable('2026-12-02T10:02:00Z')));
        $this->actingAs($this->actor)->withSession(['crm.site_id' => $this->site->id]);
        $component = Livewire::test(ReportPage::class, ['kind' => 'sales'])->assertSee('24.000')->assertSee('30.000');
        $component->set('costAsOf', '2026-12-02T16:59')->call('applyFilters')->assertHasNoErrors()->assertSee('Chưa đủ giá nhập')->assertSee('30.000');
        $component->set('costAsOf', '2026-12-02T17:00:30')->call('applyFilters')->assertHasNoErrors()->assertSee('20.000')->assertSee('30.000');
        $component->set('costAsOf', '2026-12-02T17:01:00')->call('applyFilters')->assertHasNoErrors()->assertSee('24.000')->assertSee('30.000');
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

    public function test_deep_link_names_its_target_site_and_requires_matching_context_before_preparing_a_price(): void
    {
        $this->stock(['2']);
        $other = Site::factory()->create(['name' => 'Điểm cần nhập giá B']);
        $this->actor->sites()->attach($other);
        $draft = app(SaveOpeningBalance::class)->handle($this->actor, 'cost-deep-opening', [
            'site_id' => $other->id, 'code' => 'COST-DEEP-OPEN', 'opening_at' => '2026-12-01T16:00:00Z', 'count_confirmed' => true, 'counted_total_qty' => '3',
            'lines' => [['lot_code' => 'COST-DEEP-LOT', 'product_id' => $this->product->id, 'condition' => 'SELLABLE', 'qty' => '3', 'origin_received_at' => '2026-11-22T01:00:00Z']],
        ]);
        app(PostOpeningBalance::class)->handle($this->actor, 'cost-deep-post', ['opening_balance_id' => $draft['document_id'], 'version' => 1]);
        $lot = Lot::query()->where('opening_balance_id', $draft['document_id'])->sole();
        $this->actingAs($this->actor)->withSession(['crm.site_id' => $this->site->id]);
        Livewire::test(LotCosts::class)->assertSee($this->lots[0]->lot_code)->assertSee('COST-DEEP-LOT')
            ->assertSeeHtml(route('crm.lot-costs.show', ['lot' => $lot->id, 'site_id' => $other->id]));
        $this->get(route('crm.lot-costs.show', $lot))->assertOk()->assertSee('COST-DEEP-LOT');

        Livewire::withQueryParams(['site_id' => $other->id])->test(LotCosts::class)
            ->assertSee('Điểm cần nhập giá B')->assertSee('dusk="cost-site-mismatch"', false)->assertSee('COST-DEEP-LOT')
            ->set('prices.'.$lot->id.'.unit_cost', '10000')->set('prices.'.$lot->id.'.reason', 'Giá xác nhận')
            ->call('reviewPrices')->assertStatus(422);
        $this->assertDatabaseCount('lot_cost_versions', 0);
    }
}
