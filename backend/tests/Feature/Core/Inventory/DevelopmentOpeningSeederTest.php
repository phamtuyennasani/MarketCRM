<?php

namespace Tests\Feature\Core\Inventory;

use App\Models\Lot;
use App\Models\OpeningBalance;
use App\Models\Site;
use App\Models\StockBalance;
use Database\Seeders\DevelopmentOpeningSeeder;
use Database\Seeders\DevelopmentSeeder;
use LogicException;

class DevelopmentOpeningSeederTest extends InventoryPostingTestCase
{
    public function test_demo_stock_uses_actions_reconciles_and_does_not_repeat_or_overwrite_after_posting(): void
    {
        config(['crm.development_password' => 'Fixture-password-12345']);
        $this->seed(DevelopmentSeeder::class);
        $this->seed(DevelopmentOpeningSeeder::class);
        $this->assertSame(4, Site::query()->where('opening_status', 'READY_TO_OPERATE')->count());
        $this->assertDatabaseCount('opening_balances', 4);
        $this->assertDatabaseCount('stock_events', 4);
        $this->assertDatabaseCount('stock_movements', 5);
        $this->assertDatabaseCount('stock_balances', 5);
        $this->assertDatabaseCount('lots', 3);
        $this->assertDatabaseCount('request_results', 8);
        $this->assertSame('17.000', Lot::query()->where('lot_code', 'DEMO-LOT-CA-CHUA')->sole()->original_qty);
        $this->assertSame('24.250', StockBalance::query()->selectRaw('SUM(qty) AS total')->sole()->getAttribute('total'));
        $this->assertSame('0.000', OpeningBalance::query()->where('code', 'DEMO-OPENING-D03')->sole()->total_qty);
        $this->artisan('crm:reconcile-inventory')->assertExitCode(0);
        OpeningBalance::query()->where('code', 'DEMO-OPENING-D01')->update(['notes' => 'Ghi chú giữ nguyên']);
        $this->seed(DevelopmentOpeningSeeder::class);
        $this->assertDatabaseCount('stock_events', 4);
        $this->assertDatabaseCount('request_results', 8);
        $this->assertDatabaseHas('opening_balances', ['code' => 'DEMO-OPENING-D01', 'notes' => 'Ghi chú giữ nguyên']);
    }

    public function test_demo_opening_seeder_refuses_production_before_reading_or_writing_data(): void
    {
        $this->app->instance('env', 'production');
        try {
            app(DevelopmentOpeningSeeder::class)->run();
            $this->fail('Demo stock must never be seeded in production.');
        } catch (LogicException $exception) {
            $this->assertStringContainsString('restricted', $exception->getMessage());
        } finally {
            // DatabaseMigrations must tear down using its isolated test environment.
            $this->app->instance('env', 'testing');
        }
    }
}
