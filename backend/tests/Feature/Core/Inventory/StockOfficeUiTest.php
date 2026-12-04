<?php

namespace Tests\Feature\Core\Inventory;

use App\Livewire\Inventory\Stock\Index;
use App\Models\Lot;
use App\Models\OpeningBalance;
use App\Models\Product;
use App\Models\RequestResult;
use App\Models\Site;
use App\Models\StockBalance;
use App\Models\StockEvent;
use App\Models\StockLocation;
use App\Models\StockMovement;
use App\Support\Clock\Clock;
use DateTimeImmutable;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\Unit\Shared\FrozenClock;

class StockOfficeUiTest extends InventoryPostingTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['crm_ui.modules.stock.enabled' => true]);
        $this->app->instance(Clock::class, new FrozenClock(new DateTimeImmutable('2026-12-04T10:00:00Z')));
    }

    public function test_office_groups_lots_by_product_and_site_then_discloses_lots_without_operating_context_or_writes(): void
    {
        $a = Site::factory()->create(['code' => 'OFFICE-A']);
        $b = Site::factory()->create(['code' => 'OFFICE-B']);
        $private = Site::factory()->create(['code' => 'PRIVATE-C']);
        $product = Product::factory()->create(['name' => 'Bắp cải văn phòng']);
        $first = $this->stockAt($a, $product, '100.000', 'LOT-OFFICE-A1');
        $this->stockAt($a, $product, '100.000', 'LOT-OFFICE-A2');
        $this->stockAt($b, $product, '7.000', 'LOT-OFFICE-B');
        $this->stockAt($private, $product, '999.000', 'LOT-PRIVATE-C');
        $reader = $this->postingActor([$a, $b], ['stock.view']);
        $this->actingAs($reader)->withSession(['crm.site_id' => $a->id]);
        $claims = RequestResult::query()->count();
        $events = StockEvent::query()->count();
        $page = Livewire::test(Index::class)->assertViewIs('livewire.office.inventory.stock.index')
            ->assertSet('siteFilter', '')->assertSee('207 <small>kg</small>', false)->assertDontSee('LOT-OFFICE-A1')->assertDontSee('LOT-PRIVATE-C')->assertDontSee('PRIVATE-C')
            ->assertViewHas('records', fn (LengthAwarePaginator $rows): bool => $rows->total() === 2 && $rows->items()[0]['product']['id'] === $product->id)
            ->assertViewHas('summary', fn (array $summary): bool => $summary['qty'] === '207.000')
            ->set('tab', 'movements')->assertViewHas('records', fn (LengthAwarePaginator $rows): bool => $rows->total() === 2)
            ->call('showDetails', $a->id, $product->id)->assertSee('LOT-OFFICE-A1')->assertSee('LOT-OFFICE-A2')->assertSee('Ngày FIFO')
            ->assertDontSee('LOT-OFFICE-B')->assertDontSee('LOT-PRIVATE-C')
            ->assertSee(route('crm.lots.show', ['lot' => $first->id, 'site_id' => $a->id]), false)
            ->assertViewHas('detail', fn (array $detail): bool => $detail['stock']['qty'] === '200.000' && $detail['lots']->total() === 2 && $detail['history']->total() === 0);
        $page->call('closeDetails')->assertSet('detailProductId', '')->assertDispatched('stock-detail-closed', key: $a->id.'/'.$product->id)
            ->call('showDetails', $a->id, $product->id);
        $page->set('siteFilter', strtoupper($b->id))->assertSet('siteFilter', $b->id)->assertSet('detailSiteId', '')
            ->assertViewHas('detail', null)->assertNotDispatched('stock-detail-closed')->assertViewHas('summary', fn (array $summary): bool => $summary['qty'] === '7.000')
            ->assertViewHas('records', fn (LengthAwarePaginator $rows): bool => $rows->total() === 1 && $rows->items()[0]['site_id'] === $b->id);
        $this->assertSame($a->id, session('crm.site_id'));
        $this->assertSame($claims, RequestResult::query()->count());
        $this->assertSame($events, StockEvent::query()->count());
        $this->assertSame('100.000', StockBalance::query()->where('lot_id', $first->id)->sole()->qty);
    }

    public function test_search_and_condition_are_shareable_and_invalid_search_is_retained_until_cleared(): void
    {
        $site = Site::factory()->create();
        $product = Product::factory()->create(['code' => 'BC-OFFICE', 'name' => 'Bắp cải']);
        $lot = $this->stockAt($site, $product, '100.000', 'FILTER-LOT');
        $balance = StockBalance::query()->where('lot_id', $lot->id)->sole();
        StockBalance::factory()->create(['location_id' => $balance->location_id, 'lot_id' => $lot->id, 'condition' => 'HOLD', 'qty' => '2.000']);
        $this->stockAt($site, Product::factory()->create(['name' => 'Cà rốt']), '7.000', 'OTHER-LOT');
        $this->actingAs($this->postingActor([$site], ['stock.view']));
        Livewire::withQueryParams(['search' => 'Bắp', 'condition' => 'HOLD'])->test(Index::class)
            ->assertSet('search', 'Bắp')->assertSet('condition', 'HOLD')
            ->assertViewHas('records', fn (LengthAwarePaginator $rows): bool => $rows->total() === 1 && $rows->items()[0]['qty'] === '2.000')
            ->set('condition', '')->assertViewHas('summary', fn (array $summary): bool => $summary['qty'] === '102.000')
            ->set('search', 'BC-OFFICE')->assertViewHas('records', fn (LengthAwarePaginator $rows): bool => $rows->total() === 1)
            ->set('search', str_repeat('a', 121))->assertSet('search', str_repeat('a', 121))->assertSee('120 ký tự')
            ->assertViewHas('records', fn (LengthAwarePaginator $rows): bool => $rows->total() === 0)
            ->call('clearFilters')->assertSet('search', '')->assertSet('condition', '')->assertSet('asOf', '')->assertSet('siteFilter', '')
            ->assertViewHas('summary', fn (array $summary): bool => $summary['qty'] === '109.000');
    }

    public function test_historical_detail_uses_the_same_local_time_and_condition_filters_as_the_product_total(): void
    {
        $site = Site::factory()->create();
        $product = Product::factory()->create();
        $first = $this->stockAt($site, $product, '99.000', 'HISTORY-EARLY');
        $second = $this->stockAt($site, $product, '99.000', 'HISTORY-LATE');
        $reader = $this->postingActor([$site], ['stock.view']);
        foreach ([[$first, '2026-12-04T09:00:00Z'], [$second, '2026-12-04T10:00:00Z']] as [$lot, $postedAt]) {
            $location = StockBalance::query()->where('lot_id', $lot->id)->sole()->location_id;
            $event = StockEvent::factory()->create(['actor_id' => $reader->id, 'posted_at' => new DateTimeImmutable($postedAt)]);
            StockMovement::factory()->create(['event_id' => $event->id, 'event_type' => 'OPENING', 'location_id' => $location,
                'site_id' => $site->id, 'location_type' => 'SITE', 'lot_id' => $lot->id, 'condition' => 'SELLABLE', 'qty_delta' => '100.001']);
        }
        $this->actingAs($reader);
        Livewire::withQueryParams(['as_of' => '2026-12-04T16:30:00', 'condition' => 'SELLABLE'])->test(Index::class)
            ->assertSet('asOf', '2026-12-04T16:30:00')
            ->assertSee('100,001 <small>kg</small>', false)->assertSee('Giờ Việt Nam')
            ->assertViewHas('summary', fn (array $summary): bool => $summary['qty'] === '100.001')
            ->call('showDetails', $site->id, $product->id)->assertSee('HISTORY-EARLY')->assertDontSee('HISTORY-LATE')
            ->assertViewHas('detail', fn (array $detail): bool => $detail['stock']['qty'] === '100.001' && $detail['lots']->total() === 1 && $detail['history']->total() === 1)
            ->set('asOf', '2026-12-04T17:00:00')->assertSet('detailProductId', '')
            ->assertViewHas('summary', fn (array $summary): bool => $summary['qty'] === '200.002')
            ->call('showDetails', $site->id, $product->id)->assertSee('HISTORY-LATE')
            ->assertViewHas('detail', fn (array $detail): bool => $detail['lots']->total() === 2 && $detail['history']->total() === 2)
            ->set('asOf', '2026-02-30T10:00:00')->assertSet('asOf', '2026-02-30T10:00:00')->assertSee('không hợp lệ')
            ->set('asOf', '2027-01-01T10:00:00')->assertSet('asOf', '2027-01-01T10:00:00')->assertSee('tương lai');
    }

    public function test_detail_cannot_select_an_unassigned_site_or_escape_the_local_filter_and_revocation_is_rechecked(): void
    {
        $a = Site::factory()->create();
        $b = Site::factory()->create();
        $private = Site::factory()->create();
        $product = Product::factory()->create();
        foreach ([$a, $b, $private] as $site) {
            $this->stockAt($site, $product, '1.000', 'ACL-'.$site->code);
        }
        $reader = $this->postingActor([$a, $b], ['stock.view']);
        $this->actingAs($reader);
        Livewire::test(Index::class)->call('showDetails', $private->id, $product->id)->assertForbidden();
        Livewire::test(Index::class)->set('siteFilter', $b->id)->call('showDetails', $a->id, $product->id)->assertForbidden();
        Livewire::test(Index::class)->set('search', 'Không trùng sản phẩm')->call('showDetails', $a->id, $product->id)->assertNotFound();
        Livewire::test(Index::class)->call('showDetails', $a->id, (string) Str::uuid())->assertNotFound();
        Livewire::test(Index::class)->call('showDetails', 'invalid', $product->id)->assertHasErrors(['site_id']);
        $page = Livewire::test(Index::class)->call('showDetails', $a->id, $product->id)->assertSet('detailSiteId', $a->id);
        $reader->roles()->detach();
        $page->call('$refresh')->assertForbidden();
    }

    public function test_detail_lot_pagination_keeps_the_full_product_total_and_resets_when_filters_change(): void
    {
        $site = Site::factory()->create();
        $product = Product::factory()->create();
        foreach (range(1, 21) as $number) {
            $this->stockAt($site, $product, '100.000', 'PAGED-LOT-'.$number);
        }
        $this->actingAs($this->postingActor([$site], ['stock.view']));
        Livewire::test(Index::class)->assertViewHas('records', fn (LengthAwarePaginator $rows): bool => $rows->total() === 1 && $rows->items()[0]['qty'] === '2100.000')
            ->call('showDetails', $site->id, $product->id)
            ->assertViewHas('detail', fn (array $detail): bool => $detail['lots']->total() === 21 && $detail['lots']->count() === 10)
            ->call('gotoPage', 3, 'lotsPage')
            ->assertViewHas('detail', fn (array $detail): bool => $detail['lots']->currentPage() === 3 && $detail['lots']->count() === 1 && $detail['stock']['qty'] === '2100.000')
            ->assertViewHas('records', fn (LengthAwarePaginator $rows): bool => $rows->currentPage() === 1)
            ->set('condition', 'SELLABLE')->assertSet('detailSiteId', '')->assertViewHas('detail', null)
            ->call('showDetails', $site->id, $product->id)
            ->assertViewHas('detail', fn (array $detail): bool => $detail['lots']->currentPage() === 1);
    }

    public function test_disabled_pilot_keeps_the_legacy_per_lot_view_and_movement_tab(): void
    {
        config(['crm_ui.modules.stock.enabled' => false]);
        $site = Site::factory()->create();
        $product = Product::factory()->create();
        $this->stockAt($site, $product, '100.000', 'LEGACY-LOT-A');
        $this->stockAt($site, $product, '100.000', 'LEGACY-LOT-B');
        $this->actingAs($this->postingActor([$site], ['stock.view']));
        Livewire::test(Index::class)->assertViewIs('livewire.inventory.stock.index')->assertSee('LEGACY-LOT-A')->assertSee('LEGACY-LOT-B')
            ->assertViewHas('records', fn (LengthAwarePaginator $rows): bool => $rows->total() === 2)
            ->set('tab', 'movements')->assertViewHas('records', fn (LengthAwarePaginator $rows): bool => $rows->total() === 0);
        Livewire::test(Index::class)->call('showDetails', $site->id, $product->id)->assertNotFound();
    }

    private function stockAt(Site $site, Product $product, string $qty, string $lotCode): Lot
    {
        $location = StockLocation::query()->where('site_id', $site->id)->first()
            ?? StockLocation::factory()->create(['site_id' => $site->id]);
        $source = OpeningBalance::query()->where('site_id', $site->id)->first()
            ?? OpeningBalance::factory()->posted()->create(['site_id' => $site->id]);
        $lot = Lot::factory()->create(['opening_balance_id' => $source->id, 'product_id' => $product->id, 'lot_code' => $lotCode,
            'original_qty' => $qty, 'fifo_at' => new DateTimeImmutable('2026-12-01T01:00:00Z')]);
        StockBalance::factory()->create(['location_id' => $location->id, 'lot_id' => $lot->id, 'qty' => $qty]);

        return $lot;
    }
}
