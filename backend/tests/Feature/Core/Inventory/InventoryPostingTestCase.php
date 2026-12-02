<?php

namespace Tests\Feature\Core\Inventory;

use App\Models\Lot;
use App\Models\OpeningBalance;
use App\Models\OpeningBalanceLine;
use App\Models\Permission;
use App\Models\Role;
use App\Models\Site;
use App\Models\StockLocation;
use App\Models\User;
use App\Modules\Inventory\Sources\ConditionChangeStockSourceResolver;
use App\Modules\Inventory\Sources\CountAdjustmentStockSourceResolver;
use App\Modules\Inventory\Sources\CountWasteStockSourceResolver;
use App\Modules\Inventory\Sources\GoodsReceiptStockSourceResolver;
use App\Modules\Inventory\Sources\OpeningStockSourceResolver;
use App\Modules\Inventory\Sources\SaleReturnStockSourceResolver;
use App\Modules\Inventory\Sources\SaleReturnWasteStockSourceResolver;
use App\Modules\Inventory\Sources\SaleStockSourceResolver;
use App\Modules\Inventory\Sources\SaleVoidStockSourceResolver;
use App\Modules\Inventory\Sources\StockSourceRegistry;
use App\Modules\Inventory\Sources\TransferDispatchStockSourceResolver;
use App\Modules\Inventory\Sources\TransferReceiptStockSourceResolver;
use App\Modules\Inventory\Sources\TransferTransitWasteStockSourceResolver;
use App\Modules\Inventory\Sources\WasteDocumentStockSourceResolver;
use App\Support\Clock\Clock;
use App\Support\Database\TestDatabaseGuard;
use App\Support\Decimal\Quantity;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Str;

abstract class InventoryPostingTestCase extends TestCase
{
    use DatabaseMigrations;

    protected function beforeRefreshingDatabase(): void
    {
        app(TestDatabaseGuard::class)->assertSafe();
    }

    protected function postingActor(array $sites, array $permissions = ['opening-balances.manage', 'inventory.adjust']): User
    {
        $actor = User::factory()->create();
        $role = Role::factory()->create();
        foreach ($permissions as $code) {
            $permission = Permission::query()->firstOrCreate(['code' => $code], ['name' => $code, 'is_site_scoped' => true]);
            $role->permissions()->syncWithoutDetaching([$permission->id]);
        }
        $actor->roles()->attach($role);
        $actor->sites()->attach(collect($sites)->pluck('id'));

        return $actor;
    }

    protected function openingFixture(array $quantities = ['SELLABLE' => '12.350'], ?Site $site = null, ?User $actor = null): array
    {
        $site ??= Site::factory()->create();
        $actor ??= $this->postingActor([$site]);
        $total = Quantity::of('0.000');
        foreach ($quantities as $qty) {
            $total = $total->plus(Quantity::of($qty));
        }
        $source = OpeningBalance::factory()->posted()->create(['site_id' => $site->id, 'created_by' => $actor->id, 'posted_by' => $actor->id,
            'total_qty' => $total->toString(), 'counted_total_qty' => $total->toString(), 'posted_at' => app(Clock::class)->now()]);
        $lot = Lot::factory()->create(['opening_balance_id' => $source->id, 'original_qty' => $total->toString()]);
        $location = StockLocation::factory()->create(['site_id' => $site->id]);
        $lines = [];
        foreach ($quantities as $condition => $qty) {
            OpeningBalanceLine::factory()->create(['opening_balance_id' => $source->id, 'lot_id' => $lot->id, 'line_no' => count($lines) + 1, 'condition' => $condition, 'qty' => $qty]);
            $lines[] = ['site_id' => $site->id, 'location_id' => $location->id, 'lot_id' => $lot->id, 'condition' => $condition,
                'qty_delta' => $qty, 'shift_id' => null, 'business_period_id' => null];
        }

        return compact('site', 'actor', 'source', 'lot', 'location', 'lines');
    }

    protected function registerFixture(array $sites, array $lines): string
    {
        $id = (string) Str::uuid();
        // A fresh test registry cannot replace the production OPENING resolver.
        $registry = new StockSourceRegistry(app(OpeningStockSourceResolver::class), app(GoodsReceiptStockSourceResolver::class), app(SaleStockSourceResolver::class),
            app(ConditionChangeStockSourceResolver::class), app(WasteDocumentStockSourceResolver::class), app(CountWasteStockSourceResolver::class), app(CountAdjustmentStockSourceResolver::class),
            app(SaleVoidStockSourceResolver::class), app(SaleReturnStockSourceResolver::class), app(SaleReturnWasteStockSourceResolver::class),
            app(TransferDispatchStockSourceResolver::class), app(TransferReceiptStockSourceResolver::class), app(TransferTransitWasteStockSourceResolver::class));
        $registry->register('FIXTURE', new FixtureStockSourceResolver($id, $sites, $lines));
        $this->app->instance(StockSourceRegistry::class, $registry);

        return $id;
    }
}
