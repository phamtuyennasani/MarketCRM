<?php

namespace Tests\Feature\Core\Inventory;

use App\Models\Lot;
use App\Models\OpeningBalance;
use App\Models\Product;
use App\Models\Shift;
use App\Models\Site;
use App\Models\StockBalance;
use App\Models\StockEvent;
use App\Models\StockLocation;
use App\Models\StockMovement;
use App\Models\User;
use App\Modules\Inventory\Queries\InventoryQuery;
use App\Support\Clock\Clock;
use App\Support\Http\PageParameters;
use DateTimeImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\DB;
use Tests\Unit\Shared\FrozenClock;

class ProductStockQueryTest extends InventoryPostingTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->app->instance(Clock::class, new FrozenClock(new DateTimeImmutable('2026-12-04T10:00:00.123456Z')));
    }

    public function test_all_lots_are_summed_before_group_pagination_and_detail_keeps_the_lots(): void
    {
        $site = Site::factory()->create();
        $actor = $this->postingActor([$site], ['stock.view']);
        $product = Product::factory()->create(['code' => 'GROUP-A', 'name' => 'Bắp cải']);
        $other = Product::factory()->create(['code' => 'GROUP-B', 'name' => 'Cà rốt']);
        $location = StockLocation::factory()->create(['site_id' => $site->id]);
        foreach (range(1, 21) as $index) {
            $this->balance($site, $location, $product, '100.000');
        }
        $this->balance($site, $location, $other, '5.125');

        $page = $this->productStock($actor, [$site->id], [], 1, 1);
        $this->assertSame(2, $page['total']);
        $this->assertCount(1, $page['data']);
        $this->assertSame($product->id, $page['data'][0]['product']['id']);
        $this->assertSame('2100.000', $page['data'][0]['qty']);
        $this->assertSame('2105.125', $page['summary']['qty']);
        $second = $this->productStock($actor, [$site->id], [], 2, 1);
        $this->assertSame($other->id, $second['data'][0]['product']['id']);
        $this->assertSame($page['summary'], $second['summary']);

        $detail = app(InventoryQuery::class)->balancesForSites($actor, [$site->id], ['site_id' => $site->id, 'product_id' => $product->id], PageParameters::fromArray(['per_page' => 100]));
        $this->assertSame(21, $detail['total']);
        $this->assertCount(21, array_unique(array_column(array_column($detail['data'], 'lot'), 'id')));
        $this->assertSame('100.000', $detail['data'][0]['qty']);
        $this->assertArrayNotHasKey('lot', $page['data'][0]);
        $this->assertArrayNotHasKey('supplier', $page['data'][0]);
        $this->assertArrayNotHasKey('unit_cost', $page['data'][0]);
    }

    public function test_group_keys_separate_sites_and_product_ids_even_when_product_names_match(): void
    {
        $a = Site::factory()->create();
        $b = Site::factory()->create();
        $actor = $this->postingActor([$a, $b], ['stock.view']);
        $product = Product::factory()->create(['code' => 'SAME-A', 'name' => 'Cải']);
        $other = Product::factory()->create(['code' => 'SAME-B', 'name' => 'Cải']);
        $aLocation = StockLocation::factory()->create(['site_id' => $a->id]);
        $bLocation = StockLocation::factory()->create(['site_id' => $b->id]);
        $this->balance($a, $aLocation, $product, '100.000');
        $this->balance($a, $aLocation, $product, '100.000');
        $this->balance($b, $bLocation, $product, '7.000');
        $this->balance($a, $aLocation, $other, '3.000');

        $result = $this->productStock($actor, [$a->id, $b->id]);
        $this->assertSame(3, $result['total']);
        $keyed = collect($result['data'])->keyBy(fn (array $row): string => $row['site_id'].'/'.$row['product']['id']);
        $this->assertSame('200.000', $keyed[$a->id.'/'.$product->id]['qty']);
        $this->assertSame('7.000', $keyed[$b->id.'/'.$product->id]['qty']);
        $this->assertSame('3.000', $keyed[$a->id.'/'.$other->id]['qty']);
        $this->assertSame('210.000', $result['summary']['qty']);
    }

    public function test_sellable_hold_and_total_stay_exact_and_transit_is_not_on_site_stock(): void
    {
        $site = Site::factory()->create();
        $actor = $this->postingActor([$site], ['stock.view']);
        $product = Product::factory()->create();
        $location = StockLocation::factory()->create(['site_id' => $site->id]);
        $lot = $this->balance($site, $location, $product, '900719925474099.123');
        $this->balance($site, $location, $product, '0.002');
        StockBalance::factory()->create(['location_id' => $location->id, 'lot_id' => $lot->id, 'condition' => 'HOLD', 'qty' => '0.002']);
        $transit = StockLocation::factory()->transit()->create();
        StockBalance::factory()->create(['location_id' => $transit->id, 'lot_id' => $lot->id, 'qty' => '999.999']);

        $result = $this->productStock($actor, [$site->id]);
        $this->assertSame(1, $result['total']);
        $this->assertSame('900719925474099.125', $result['data'][0]['sellable_qty']);
        $this->assertSame('0.002', $result['data'][0]['hold_qty']);
        $this->assertSame('900719925474099.127', $result['data'][0]['qty']);
        $this->assertSame('900719925474099.127', $result['summary']['qty']);

        $hold = $this->productStock($actor, [$site->id], ['condition' => 'HOLD']);
        $this->assertSame('0.002', $hold['data'][0]['qty']);
        $this->assertSame('0.000', $hold['summary']['sellable_qty']);
        $this->assertSame('0.002', $hold['summary']['hold_qty']);
    }

    public function test_historical_groups_use_posted_ledger_time_not_current_balances_and_exclude_transit(): void
    {
        $site = Site::factory()->create();
        $actor = $this->postingActor([$site], ['stock.view']);
        $product = Product::factory()->create();
        $location = StockLocation::factory()->create(['site_id' => $site->id]);
        $first = $this->balance($site, $location, $product, '99.000');
        $second = $this->balance($site, $location, $product, '99.000');
        $event = StockEvent::factory()->create(['actor_id' => $actor->id]);
        foreach ([[$first, '100.001'], [$second, '100.002']] as $index => [$lot, $qty]) {
            StockMovement::factory()->create(['event_id' => $event->id, 'event_type' => 'OPENING', 'line_no' => $index + 1,
                'location_id' => $location->id, 'site_id' => $site->id, 'location_type' => 'SITE', 'lot_id' => $lot->id, 'qty_delta' => $qty]);
        }
        $shift = Shift::factory()->create(['site_id' => $site->id]);
        $transit = StockLocation::factory()->transit()->create();
        $dispatch = StockEvent::factory()->create(['type' => 'TRANSFER_DISPATCH', 'source_document_type' => 'TRANSFER', 'source_document_id' => $transit->transfer_id, 'actor_id' => $actor->id]);
        StockMovement::factory()->create(['event_id' => $dispatch->id, 'event_type' => 'TRANSFER_DISPATCH',
            'location_id' => $transit->id, 'site_id' => $site->id, 'location_type' => 'TRANSIT', 'lot_id' => $first->id, 'qty_delta' => '9.000',
            'shift_id' => $shift->id, 'business_period_id' => $shift->business_period_id]);
        // Read-only query fixtures deliberately differ from today's balances;
        // transfer/source atomicity is verified by the existing action suites.
        $before = $this->productStock($actor, [$site->id], ['as_of' => '2026-12-04T10:00:00.123455Z']);
        $this->assertSame(0, $before['total']);
        $this->assertSame('0.000', $before['summary']['qty']);
        $at = $this->productStock($actor, [$site->id], ['as_of' => '2026-12-04T10:00:00.123456Z']);
        $this->assertSame(1, $at['total']);
        $this->assertSame('200.003', $at['data'][0]['qty']);
        $this->assertSame('2026-12-04T10:00:00.123456Z', $at['data'][0]['updated_at']);
        $this->assertSame('200.003', $at['summary']['qty']);
        $this->assertSame('198.000', $this->productStock($actor, [$site->id])['summary']['qty']);
    }

    public function test_group_rows_count_and_summary_share_one_snapshot_when_balance_changes(): void
    {
        $site = Site::factory()->create();
        $actor = $this->postingActor([$site], ['stock.view']);
        $product = Product::factory()->create();
        $location = StockLocation::factory()->create(['site_id' => $site->id]);
        $this->balance($site, $location, $product, '100.000');
        $this->balance($site, $location, $product, '100.000');
        $changed = false;
        DB::listen(function (QueryExecuted $event) use (&$changed): void {
            if (! $changed && $event->connectionName === 'mysql_report' && str_contains($event->sql, 'products_at_sites')) {
                $changed = true;
                StockBalance::query()->update(['qty' => '99.000']);
            }
        });

        $result = $this->productStock($actor, [$site->id]);
        $this->assertTrue($changed);
        $this->assertSame(1, $result['total']);
        $this->assertSame('200.000', $result['summary']['qty']);
        $this->assertSame('200.000', $result['data'][0]['qty']);
        $this->assertSame('198.000', $this->productStock($actor, [$site->id])['summary']['qty']);
    }

    public function test_filters_apply_before_group_count_and_summary_without_lot_or_cost_metadata(): void
    {
        $site = Site::factory()->create();
        $actor = $this->postingActor([$site], ['stock.view']);
        $product = Product::factory()->create(['code' => 'BC-001', 'name' => 'Bắp cải']);
        $other = Product::factory()->create(['code' => 'CR-001', 'name' => 'Cà rốt']);
        $location = StockLocation::factory()->create(['site_id' => $site->id]);
        $this->balance($site, $location, $product, '100.000');
        $this->balance($site, $location, $product, '100.000');
        $this->balance($site, $location, $other, '7.000');
        foreach ([['search' => 'Bắp'], ['search' => 'BC-001'], ['product_id' => $product->id]] as $filters) {
            $result = $this->productStock($actor, [$site->id], $filters);
            $this->assertSame(1, $result['total']);
            $this->assertSame('200.000', $result['summary']['qty']);
            $this->assertSame($product->id, $result['data'][0]['product']['id']);
            $this->assertEqualsCanonicalizing(['site_id', 'product', 'qty', 'sellable_qty', 'hold_qty', 'updated_at'], array_keys($result['data'][0]));
        }
        $empty = $this->productStock($actor, [$site->id], ['search' => 'không có sản phẩm này']);
        $this->assertSame(0, $empty['total']);
        $this->assertSame([], $empty['data']);
        $this->assertSame(['qty' => '0.000', 'sellable_qty' => '0.000', 'hold_qty' => '0.000'], $empty['summary']);
    }

    public function test_every_site_is_authorized_before_reading_or_summing_and_empty_scope_is_forbidden(): void
    {
        $allowed = Site::factory()->create();
        $private = Site::factory()->create();
        $actor = $this->postingActor([$allowed], ['stock.view']);
        $product = Product::factory()->create();
        $this->balance($allowed, StockLocation::factory()->create(['site_id' => $allowed->id]), $product, '1.000');
        $this->balance($private, StockLocation::factory()->create(['site_id' => $private->id]), $product, '999.000');
        $this->assertSame('1.000', $this->productStock($actor, [$allowed->id])['summary']['qty']);
        foreach ([[$private->id], [$allowed->id, $private->id], []] as $scope) {
            try {
                $this->productStock($actor, $scope);
                $this->fail('An unauthorized or empty scope must not expose an aggregate.');
            } catch (AuthorizationException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    /**
     * Query-only fixture. It does not claim any domain command was executed.
     */
    private function balance(Site $site, StockLocation $location, Product $product, string $qty): Lot
    {
        $source = OpeningBalance::query()->where('site_id', $site->id)->first()
            ?? OpeningBalance::factory()->posted()->create(['site_id' => $site->id]);
        $lot = Lot::factory()->create(['opening_balance_id' => $source->id, 'product_id' => $product->id, 'original_qty' => $qty]);
        StockBalance::factory()->create(['location_id' => $location->id, 'lot_id' => $lot->id, 'qty' => $qty]);

        return $lot;
    }

    /**
     * @param  list<string>  $siteIds
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    private function productStock(User $actor, array $siteIds, array $filters = [], int $page = 1, int $perPage = 20): array
    {
        return app(InventoryQuery::class)->productBalancesForSites($actor, $siteIds, $filters, PageParameters::fromArray(['page' => $page, 'per_page' => $perPage]));
    }
}
