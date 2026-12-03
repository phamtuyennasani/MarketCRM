<?php

namespace Tests\Feature\Core\Reporting;

use App\Livewire\Reports\ReportPage;
use App\Models\Lot;
use App\Models\Permission;
use App\Models\Site;
use App\Modules\Inventory\Actions\ChangeStockCondition;
use App\Modules\Inventory\Actions\PostOpeningBalance;
use App\Modules\Inventory\Actions\SaveOpeningBalance;
use Livewire\Livewire;

class ReportUiFiltersTest extends ValuationTestCase
{
    public function test_lot_and_condition_filters_apply_to_stock_while_sales_remain_independent_and_can_be_cleared(): void
    {
        $this->stock(['8', '30']);
        $this->postSale($this->confirmed($this->input('2')));
        app(ChangeStockCondition::class)->handle($this->actor, 'ui-filter-hold', ['site_id' => $this->site->id,
            'expected_shift_id' => $this->shift, 'from_condition' => 'SELLABLE', 'to_condition' => 'HOLD',
            'reason' => 'Tạm giữ ba kg', 'lines' => [['lot_id' => $this->lots[0]->id, 'qty' => '3']]]);
        $this->actingAs($this->actor)->withSession(['crm.site_id' => $this->site->id]);
        $component = Livewire::test(ReportPage::class, ['kind' => 'dashboard'])->assertSee('Trạng thái tồn')
            ->assertSee('dusk="dashboard-charts"', false)->assertSee('Doanh thu theo kỳ')
            ->assertSee($this->lots[0]->lot_code)->assertSee($this->lots[1]->lot_code)
            ->set('lotId', $this->lots[0]->id)->set('condition', 'HOLD')->call('applyFilters')->assertHasNoErrors()
            ->assertViewHas('report', fn (array $report): bool => $report['filters']['lot_id'] === $this->lots[0]->id
                && $report['filters']['condition'] === 'HOLD' && $report['summary']['stock']['system_stock_qty'] === '3.000'
                && $report['summary']['stock']['hold_qty'] === '3.000' && $report['summary']['sold_qty'] === '2.000'
                && $report['charts']['sites'][$this->site->id] === $report['summary']['net_sales_amount']
                && $report['charts']['periods'][0]['value'] === $report['summary']['net_sales_amount']);
        $component->set('lotId', '')->set('condition', '')->call('applyFilters')->assertHasNoErrors()
            ->assertViewHas('report', fn (array $report): bool => ! isset($report['filters']['lot_id'], $report['filters']['condition'])
                && $report['summary']['stock']['system_stock_qty'] === '36.000' && $report['summary']['sold_qty'] === '2.000');
    }

    public function test_picker_only_lists_lots_in_selected_authorized_sites_and_clears_the_previous_site_lot(): void
    {
        $this->stock(['2']);
        $other = Site::factory()->create();
        $otherLot = $this->otherSiteLot($other);
        $this->actingAs($this->actor)->withSession(['crm.site_id' => $this->site->id]);
        $component = Livewire::test(ReportPage::class, ['kind' => 'stock'])->assertSee($this->lots[0]->lot_code)
            ->assertDontSee($otherLot->lot_code)->set('siteIds', [$other->id])->call('applyFilters')->assertHasNoErrors()
            ->assertSee($otherLot->lot_code)->assertDontSee($this->lots[0]->lot_code)
            ->set('lotId', $otherLot->id)->call('applyFilters')->assertSet('lotId', $otherLot->id);
        $component->set('siteIds', [$this->site->id])->call('applyFilters')->assertSet('lotId', '')
            ->assertSee($this->lots[0]->lot_code)->assertDontSee($otherLot->lot_code);
    }

    public function test_revoking_stock_permission_keeps_only_sold_lots_and_clears_inaccessible_stock_filters(): void
    {
        $this->stock(['8', '30']);
        $this->postSale($this->confirmed($this->input('8')));
        $other = Site::factory()->create();
        $private = $this->otherSiteLot($other);
        $this->actor->sites()->detach($other);
        $this->actingAs($this->actor)->withSession(['crm.site_id' => $this->site->id]);
        $component = Livewire::test(ReportPage::class, ['kind' => 'dashboard'])->assertSee($this->lots[1]->lot_code)
            ->assertDontSee($private->lot_code)->set('lotId', $this->lots[1]->id)->set('condition', 'SELLABLE')->call('applyFilters');
        $this->actor->roles()->sole()->permissions()->detach(Permission::query()->where('code', 'stock.view')->sole()->id);
        $component->call('$refresh')->assertSet('lotId', '')->assertSet('condition', '')
            ->assertDontSee('dusk="dashboard-stock-chart"', false)->assertSee('Doanh thu theo điểm bán')
            ->assertSee($this->lots[0]->lot_code)->assertDontSee($this->lots[1]->lot_code)->assertDontSee($private->lot_code)
            ->assertDontSee('dusk="report-condition"', false)
            ->assertViewHas('report', fn (array $report): bool => $report['scope']['stock_included'] === false && $report['summary']['sold_qty'] === '8.000');
    }

    public function test_selecting_an_unassigned_site_is_forbidden_instead_of_exposing_its_lot_option(): void
    {
        $this->stock(['2']);
        $other = Site::factory()->create();
        $private = $this->otherSiteLot($other);
        $this->actor->sites()->detach($other);
        $this->actingAs($this->actor)->withSession(['crm.site_id' => $this->site->id]);
        // Updating siteIds already renders the component and enforces access.
        // A forbidden response has no snapshot for a subsequent action.
        Livewire::test(ReportPage::class, ['kind' => 'stock'])->assertDontSee($private->lot_code)
            ->set('siteIds', [$other->id])->assertForbidden();
    }

    private function otherSiteLot(Site $site): Lot
    {
        $this->actor->sites()->attach($site);
        $opening = app(SaveOpeningBalance::class)->handle($this->actor, 'ui-filter-other-opening', ['site_id' => $site->id,
            'code' => 'UI-FILTER-OTHER', 'opening_at' => '2026-12-01T16:00:00Z', 'count_confirmed' => true, 'counted_total_qty' => '4',
            'lines' => [['lot_code' => 'PRIVATE-OTHER-SITE-LOT', 'product_id' => $this->product->id, 'condition' => 'SELLABLE',
                'qty' => '4', 'origin_received_at' => '2026-11-20T01:00:00Z']]]);
        app(PostOpeningBalance::class)->handle($this->actor, 'ui-filter-other-post', ['opening_balance_id' => $opening['document_id'], 'version' => 1]);

        return Lot::query()->where('opening_balance_id', $opening['document_id'])->sole();
    }
}
