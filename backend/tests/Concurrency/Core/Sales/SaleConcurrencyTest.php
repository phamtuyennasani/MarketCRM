<?php

namespace Tests\Concurrency\Core\Sales;

use App\Models\AuditLog;
use App\Models\Lot;
use App\Models\OpeningBalance;
use App\Models\Product;
use App\Models\RequestResult;
use App\Models\Role;
use App\Models\Sale;
use App\Models\Shift;
use App\Models\Site;
use App\Models\StockBalance;
use App\Models\StockEvent;
use App\Models\StockLocation;
use App\Models\StockMovement;
use App\Models\User;
use App\Modules\Inventory\Actions\PostOpeningBalance;
use App\Modules\Inventory\Actions\SaveOpeningBalance;
use App\Modules\Sales\Actions\PreviewSale;
use App\Modules\Shifts\Actions\ActivateBusinessPeriod;
use App\Modules\Shifts\Actions\CreateBusinessPeriod;
use App\Modules\Shifts\Actions\OpenShift;
use App\Support\Clock\Clock;
use App\Support\Database\TestDatabaseGuard;
use Database\Seeders\PermissionSeeder;
use DateTimeImmutable;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\UsesGuardedDatabaseMigrations;
use Tests\Unit\Shared\FrozenClock;

class SaleConcurrencyTest extends TestCase
{
    use DatabaseMigrations, UsesGuardedDatabaseMigrations {
        UsesGuardedDatabaseMigrations::runDatabaseMigrations insteadof DatabaseMigrations;
    }

    private User $actor;

    private Site $site;

    private Product $product;

    private string $periodId;

    private string $shiftId;

    private string $locationId;

    private Lot $lot;

    protected function beforeRefreshingDatabase(): void
    {
        app(TestDatabaseGuard::class)->assertSafe();
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(PermissionSeeder::class);
        app()->instance(Clock::class, new FrozenClock(new DateTimeImmutable('2026-12-02T10:00:00.123456Z')));
        $this->actor = User::factory()->create();
        $this->actor->roles()->attach(Role::query()->where('code', 'manager')->sole());
        $this->site = Site::factory()->create();
        $this->actor->sites()->attach($this->site);
        $this->product = Product::factory()->create();
        $draft = $this->draft($this->site, 'A', '1.000', '2026-11-21T01:00:00Z');
        app(PostOpeningBalance::class)->handle($this->actor, 'fixture-sales-a-opening-post', ['opening_balance_id' => $draft, 'version' => 1]);
        $period = app(CreateBusinessPeriod::class)->handle($this->actor, 'fixture-sales-period-create', ['start_date' => '2026-12-02', 'end_date' => '2026-12-03']);
        $this->periodId = $period['document_id'];
        app(ActivateBusinessPeriod::class)->handle($this->actor, 'fixture-sales-period-activate', ['business_period_id' => $this->periodId, 'version' => 1]);
        $this->shiftId = $this->open($this->site, 'A');
        $this->locationId = StockLocation::query()->where('site_id', $this->site->id)->sole()->id;
        $this->lot = Lot::query()->where('lot_code', 'RACE-LOT-A')->sole();
    }

    public function test_same_key_waits_for_the_actual_commit_and_replays_one_sale_and_one_outflow(): void
    {
        $outcomes = $this->race('same_key');
        $first = $outcomes['a']['result'];
        $replay = $outcomes['b']['result'];
        ksort($first);
        ksort($replay);
        $this->assertSame($first, $replay);
        $this->assertSame('POSTED', $first['status']);
        $this->assertSaleStock();
        $this->assertCommittedKey('race-sales-same_key');
        $this->reconciles();
    }

    public function test_two_actors_with_different_keys_cannot_both_sell_the_last_kg(): void
    {
        $second = User::factory()->create();
        $second->roles()->attach(Role::query()->where('code', 'manager')->sole());
        $second->sites()->attach($this->site);
        $outcomes = $this->race('last_quantity', ['second_actor_id' => $second->id, 'second_input' => $this->confirmed($second)]);
        $this->assertSame('POSTED', $outcomes['a']['result']['status']);
        $this->assertSame('STOCK_CHANGED', $outcomes['b']['error_code']);
        $this->assertSame(409, $outcomes['b']['status']);
        $this->assertSame('0.000', $outcomes['b']['site_read']['primary_qty']);
        $this->assertSame(1, $outcomes['b']['site_read']['sales']);
        $this->assertSaleStock();
        $this->assertSame($this->actor->id, Sale::sole()->seller_id);
        $this->assertCommittedKey('race-sales-last_quantity-a');
        $this->assertRolledBackKey('race-sales-last_quantity-b');
        $this->reconciles();
    }

    #[DataProvider('exportOrders')]
    public function test_sale_and_test_only_export_serialize_on_the_same_site_without_negative_stock(string $scenario, bool $saleWins): void
    {
        $outcomes = $this->race($scenario, ['fixture_id' => (string) Str::uuid(), 'fixture_lines' => [$this->line($this->site->id, $this->locationId, $this->lot->id, '-1.000', $this->shiftId)]]);
        $this->assertSame('0.000', StockBalance::query()->where('location_id', $this->locationId)->sole()->qty);
        $this->assertSame(1, StockMovement::query()->where('qty_delta', '<', '0')->count());
        $this->assertSame('-1.000', StockMovement::query()->where('qty_delta', '<', '0')->sole()->qty_delta);
        $this->assertSame(2, StockEvent::count());
        if ($saleWins) {
            $this->assertSame('POSTED', $outcomes['a']['result']['status']);
            $this->assertSame('STOCK_INSUFFICIENT', $outcomes['b']['error_code']);
            $this->assertSaleStock();
        } else {
            $this->assertTrue($outcomes['a']['result']['test_fixture_only']);
            $this->assertSame('STOCK_CHANGED', $outcomes['b']['error_code']);
            $this->assertDatabaseCount('sales', 0);
            $this->assertDatabaseCount('sale_groups', 0);
            $this->assertDatabaseCount('sale_items', 0);
            $this->assertSame(1, StockEvent::query()->where('source_document_type', 'SALES_RACE_FIXTURE')->count());
        }
        $this->assertSame(409, $outcomes['b']['status']);
        $this->assertSame('0.000', $outcomes['b']['site_read']['primary_qty']);
        $this->assertCommittedKey('race-sales-'.$scenario.'-a');
        $this->assertRolledBackKey('race-sales-'.$scenario.'-b');
        $this->reconciles();
    }

    public static function exportOrders(): array
    {
        return ['test export holds site first' => ['export_then_sale', false], 'sale holds site first' => ['sale_then_export', true]];
    }

    public function test_incoming_older_lot_commits_before_waiting_sale_rebuilds_all_fifo_candidates(): void
    {
        $source = Site::factory()->create();
        $this->actor->sites()->attach($source);
        $opening = $this->draft($source, 'OLD', '1.000', '2026-11-20T01:00:00Z');
        app(PostOpeningBalance::class)->handle($this->actor, 'fixture-sales-old-opening-post', ['opening_balance_id' => $opening, 'version' => 1]);
        $sourceShift = $this->open($source, 'OLD');
        $sourceLocation = StockLocation::query()->where('site_id', $source->id)->sole()->id;
        $olderLot = Lot::query()->where('lot_code', 'RACE-LOT-OLD')->sole();
        $outcomes = $this->race('older_arrival', ['fixture_id' => (string) Str::uuid(), 'fixture_lines' => [
            $this->line($source->id, $sourceLocation, $olderLot->id, '-1.000', $sourceShift),
            $this->line($this->site->id, $this->locationId, $olderLot->id, '1.000', $this->shiftId),
        ]]);
        $this->assertTrue($outcomes['a']['result']['test_fixture_only']);
        $this->assertSame('STOCK_CHANGED', $outcomes['b']['error_code']);
        $this->assertSame('2.000', $outcomes['b']['site_read']['primary_qty']);
        $this->assertDatabaseCount('sales', 0);
        $this->assertSame('0.000', StockBalance::query()->where('location_id', $sourceLocation)->sole()->qty);
        $newPreview = app(PreviewSale::class)->handle($this->actor, $this->input());
        $this->assertSame($olderLot->id, $newPreview['groups'][0]['items'][0]['lot_id']);
        $this->assertSame('2026-11-20T01:00:00.000000Z', $newPreview['groups'][0]['items'][0]['fifo_at']);
        $this->assertCommittedKey('race-sales-older_arrival-a');
        $this->assertRolledBackKey('race-sales-older_arrival-b');
        $this->reconciles();
    }

    public function test_ac67_sale_at_a_commits_while_two_openings_contend_at_b_then_b_and_explicit_zero_site_open_in_the_same_period(): void
    {
        $siteB = Site::factory()->create();
        $this->actor->sites()->attach($siteB);
        $first = $this->draft($siteB, 'B', '5.000', '2026-11-20T01:00:00Z');
        $second = $this->draft($siteB, 'B2', '7.000', '2026-11-19T01:00:00Z');
        $outcomes = $this->race('sale_during_opening', ['opening_site_id' => $siteB->id, 'opening_id' => $first, 'second_opening_id' => $second, 'period_id' => $this->periodId]);
        $this->assertSame('POSTED', $outcomes['a']['result']['status']);
        $this->assertSame('OPENING_NOT_ALLOWED', $outcomes['b']['error_code']);
        $this->assertSame('POSTED', $outcomes['c']['result']['status']);
        $this->assertSame($outcomes['c']['result']['document_id'], $outcomes['a']['independent_sale']['document_id']);
        $this->assertContains($siteB->id, $outcomes['a']['initial']['bindings']);
        $this->assertContains($this->site->id, $outcomes['c']['site_read']['bindings']);
        $this->assertSame('OPENING_IN_PROGRESS', $outcomes['a']['initial']['opening_status']);
        $this->assertSame('DRAFT', $outcomes['a']['initial']['opening_document_status']);
        $this->assertSame('READY_TO_OPERATE', $siteB->fresh()->opening_status);
        $this->assertSame('POSTED', OpeningBalance::findOrFail($first)->status);
        $this->assertSame('DRAFT', OpeningBalance::findOrFail($second)->status);
        $this->assertSame(1, OpeningBalance::query()->where('site_id', $siteB->id)->where('status', 'POSTED')->count());
        $this->assertSame('5.000', StockBalance::query()->whereHas('location', fn ($q) => $q->where('site_id', $siteB->id))->sum('qty'));
        $shiftB = Shift::findOrFail($outcomes['a']['result']['opened_shift_id']);
        $this->assertSame('OPEN', $shiftB->status);
        $this->assertSame($this->periodId, $shiftB->business_period_id);
        $this->assertSame($this->periodId, Sale::sole()->business_period_id);
        $this->assertSame('0.000', StockBalance::query()->where('location_id', $this->locationId)->sole()->qty);
        $this->assertSame(1, Sale::count());
        $this->assertCommittedKey('race-sales-sale_during_opening-a');
        $this->assertRolledBackKey('race-sales-sale_during_opening-b');
        $this->assertCommittedKey('race-sales-sale_during_opening-c');
        $zero = Site::factory()->create();
        $this->actor->sites()->attach($zero);
        $zeroDraft = app(SaveOpeningBalance::class)->handle($this->actor, 'fixture-sales-zero-save', ['site_id' => $zero->id,
            'code' => 'RACE-OPENING-ZERO', 'opening_at' => '2026-12-01T16:00:00Z', 'lines' => [], 'count_confirmed' => true, 'counted_total_qty' => '0']);
        app(PostOpeningBalance::class)->handle($this->actor, 'fixture-sales-zero-post', ['opening_balance_id' => $zeroDraft['document_id'], 'version' => 1]);
        $zeroShift = Shift::findOrFail($this->open($zero, 'ZERO'));
        $this->assertSame($this->periodId, $zeroShift->business_period_id);
        $this->assertSame('READY_TO_OPERATE', $zero->fresh()->opening_status);
        $zeroEvent = StockEvent::query()->where('source_document_id', $zeroDraft['document_id'])->sole();
        $this->assertSame(0, $zeroEvent->movements()->count());
        $this->reconciles();
    }

    private function race(string $scenario, array $extra = []): array
    {
        $outcomes = (new SalesProcessHarness)->run($scenario, [...['actor_id' => $this->actor->id, 'site_id' => $this->site->id,
            'shift_id' => $this->shiftId, 'location_id' => $this->locationId, 'input' => $this->confirmed($this->actor)], ...$extra]);
        $this->assertNotSame($outcomes['a']['connection_id'], $outcomes['b']['connection_id']);
        $this->assertSame($outcomes['b']['connection_id'], $outcomes['a']['contention']['connection_id']);
        $this->assertContains($outcomes['a']['contention']['wait_kind'], $scenario === 'same_key' ? ['request-key'] : ['site-foreign-key', 'site-select']);
        $this->assertStringContainsString('sites', $outcomes['a']['initial']['sql']);
        $this->assertStringContainsString('for update', $outcomes['a']['initial']['sql']);
        $this->assertSame(0, $outcomes['a']['initial']['sales']);
        $this->assertSame('1.000', $outcomes['a']['initial']['primary_qty']);
        if ($scenario !== 'same_key') {
            $this->assertStringContainsString('sites', $outcomes['b']['site_read']['sql']);
            $this->assertStringContainsString('for update', $outcomes['b']['site_read']['sql']);
        }
        foreach ($outcomes as $outcome) {
            $this->assertSame(config('crm.schema_profile'), $outcome['schema_profile']);
            $this->assertSame(app(Clock::class)->now()->format('Y-m-d\TH:i:s.uP'), $outcome['clock_now']);
            $this->assertSame('READ-COMMITTED', $outcome['isolation']);
            $this->assertSame(0, $outcome['transaction_level']);
        }

        return $outcomes;
    }

    private function input(): array
    {
        return ['site_id' => $this->site->id, 'expected_shift_id' => $this->shiftId, 'sale_kind' => 'RETAIL', 'customer_id' => null,
            'groups' => [['product_id' => $this->product->id, 'total_qty' => '1', 'unit_price' => '15000']]];
    }

    private function confirmed(User $actor): array
    {
        $input = $this->input();

        return [...$input, 'preview_token' => app(PreviewSale::class)->handle($actor, $input)['preview_token']];
    }

    private function draft(Site $site, string $suffix, string $qty, string $receivedAt): string
    {
        return app(SaveOpeningBalance::class)->handle($this->actor, 'fixture-sales-opening-save-'.$suffix,
            ['site_id' => $site->id, 'code' => 'RACE-OPENING-'.$suffix, 'opening_at' => '2026-12-01T16:00:00Z', 'count_confirmed' => true, 'counted_total_qty' => $qty,
                'lines' => [['lot_code' => 'RACE-LOT-'.$suffix, 'product_id' => $this->product->id, 'condition' => 'SELLABLE', 'qty' => $qty, 'origin_received_at' => $receivedAt]]])['document_id'];
    }

    private function open(Site $site, string $suffix): string
    {
        return app(OpenShift::class)->handle($this->actor, 'fixture-sales-shift-open-'.$suffix, ['site_id' => $site->id, 'business_period_id' => $this->periodId])['document_id'];
    }

    private function line(string $site, string $location, string $lot, string $quantity, string $shift): array
    {
        return ['site_id' => $site, 'location_id' => $location, 'lot_id' => $lot, 'condition' => 'SELLABLE', 'qty_delta' => $quantity,
            'shift_id' => $shift, 'business_period_id' => $this->periodId];
    }

    private function assertSaleStock(): void
    {
        $sale = Sale::sole();
        $this->assertSame('1.000', $sale->total_qty);
        $this->assertSame('15000', $sale->total_amount);
        $this->assertSame(1, $sale->groups()->count());
        $this->assertSame(1, $sale->items()->count());
        $this->assertSame('1.000', $sale->items()->sole()->qty);
        $this->assertSame(1, StockEvent::query()->where('type', 'SALE')->count());
        $this->assertSame($sale->id, StockEvent::query()->where('type', 'SALE')->sole()->source_document_id);
        $this->assertSame('-1.000', StockMovement::query()->where('event_type', 'SALE')->sole()->qty_delta);
        $this->assertSame('0.000', StockBalance::query()->where('location_id', $this->locationId)->sole()->qty);
    }

    private function assertCommittedKey(string $key): void
    {
        $this->assertSame(1, RequestResult::query()->where('request_key', $key)->count());
        $this->assertSame(2, AuditLog::query()->where('request_key', $key)->count());
    }

    private function assertRolledBackKey(string $key): void
    {
        $this->assertSame(0, RequestResult::query()->where('request_key', $key)->count());
        $this->assertSame(0, AuditLog::query()->where('request_key', $key)->count());
    }

    private function reconciles(): void
    {
        $this->assertSame(0, Artisan::call('crm:reconcile-inventory'));
        $this->assertStringContainsString('Kho khớp sổ', Artisan::output());
    }
}
