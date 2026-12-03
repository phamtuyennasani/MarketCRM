<?php

namespace Tests\Feature\Core\Inventory;

use App\Models\Lot;
use App\Models\OpeningBalance;
use App\Models\Product;
use App\Models\Role;
use App\Models\Site;
use App\Models\StockBalance;
use App\Models\Supplier;
use App\Models\User;
use App\Modules\Inventory\Actions\PostOpeningBalance;
use App\Modules\Inventory\Actions\SaveOpeningBalance;
use App\Support\Clock\Clock;
use App\Support\Database\TestDatabaseGuard;
use Database\Seeders\PermissionSeeder;
use DateTimeImmutable;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Validation\ValidationException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\UsesCommittedTransferDatabase;

class OpeningCatalogTest extends TestCase
{
    use DatabaseMigrations, UsesCommittedTransferDatabase {
        UsesCommittedTransferDatabase::runDatabaseMigrations insteadof DatabaseMigrations;
    }

    private User $actor;

    private Site $site;

    private Product $product;

    private Supplier $supplier;

    protected function beforeRefreshingDatabase(): void
    {
        app(TestDatabaseGuard::class)->assertSafe();
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(PermissionSeeder::class);
        $this->actor = User::factory()->create();
        $this->site = Site::factory()->create();
        $this->product = Product::factory()->create();
        $this->supplier = Supplier::factory()->create();
        $this->actor->roles()->attach(Role::where('code', 'manager')->sole());
        $this->actor->sites()->attach($this->site);
        app()->instance(Clock::class, new class implements Clock
        {
            public function now(): DateTimeImmutable
            {
                return new DateTimeImmutable('2026-12-02T10:00:00.123456Z');
            }
        });
    }

    /** @return array<string, array{string}> */
    public static function catalogKinds(): array
    {
        return ['product' => ['product'], 'supplier' => ['supplier']];
    }

    #[DataProvider('catalogKinds')]
    public function test_new_lot_cannot_be_saved_with_an_inactive_catalog_entry(string $kind): void
    {
        $this->{$kind}->update(['is_active' => false]);
        try {
            app(SaveOpeningBalance::class)->handle($this->actor, 'inactive-draft', $this->input());
            $this->fail('Inactive catalog entries must not create a new opening lot definition.');
        } catch (ValidationException $error) {
            $this->assertSame(['lines.0.'.$kind.'_id'], array_keys($error->errors()));
        }
        $this->assertSame('NOT_READY', $this->site->fresh()->opening_status);
        $this->assertDatabaseCount('opening_balances', 0);
        $this->assertDatabaseCount('request_results', 0);
        $this->assertNoStock();
    }

    #[DataProvider('catalogKinds')]
    public function test_catalog_deactivated_after_save_prevents_post_and_rolls_back_the_whole_command(string $kind): void
    {
        $saved = app(SaveOpeningBalance::class)->handle($this->actor, 'active-draft', $this->input());
        $document = OpeningBalance::findOrFail($saved['document_id']);
        $originalLines = $document->draft_lines;
        $this->{$kind}->update(['is_active' => false]);
        try {
            app(PostOpeningBalance::class)->handle($this->actor, 'inactive-post', ['opening_balance_id' => $document->id, 'version' => 1]);
            $this->fail('Post must recheck and lock catalog entries instead of trusting the saved draft.');
        } catch (ValidationException $error) {
            $this->assertSame(['lines.0.'.$kind.'_id'], array_keys($error->errors()));
        }
        $this->assertSame('DRAFT', $document->fresh()->status);
        $this->assertSame(1, $document->fresh()->version);
        $this->assertEquals($originalLines, $document->fresh()->draft_lines);
        $this->assertSame('OPENING_IN_PROGRESS', $this->site->fresh()->opening_status);
        $this->assertNull($this->site->fresh()->ready_at);
        $this->assertDatabaseCount('request_results', 1);
        $this->assertNoStock();
    }

    public function test_successful_save_replays_after_catalog_deactivation_without_revalidating_new_work(): void
    {
        $input = $this->input();
        $first = app(SaveOpeningBalance::class)->handle($this->actor, 'save-replay', $input);
        $this->product->update(['is_active' => false]);
        $this->supplier->update(['is_active' => false]);
        $replay = app(SaveOpeningBalance::class)->handle($this->actor, 'save-replay', $input);
        $this->assertEquals($first, $replay);
        $this->assertSame(1, OpeningBalance::sole()->version);
        $this->assertDatabaseCount('request_results', 1);
        $this->assertNoStock();
    }

    public function test_successful_post_replays_after_catalog_deactivation_with_current_read_permission(): void
    {
        $saved = app(SaveOpeningBalance::class)->handle($this->actor, 'post-replay-save', $this->input());
        $input = ['opening_balance_id' => $saved['document_id'], 'version' => 1];
        $first = app(PostOpeningBalance::class)->handle($this->actor, 'post-replay', $input);
        $this->product->update(['is_active' => false]);
        $this->supplier->update(['is_active' => false]);
        $role = $this->actor->roles()->sole();
        $role->permissions()->where('code', 'opening-balances.manage')->get()->each(fn ($permission) => $role->permissions()->detach($permission));
        $replay = app(PostOpeningBalance::class)->handle($this->actor, 'post-replay', $input);
        $this->assertEquals($first, $replay);
        $this->assertSame('3.000', StockBalance::sole()->qty);
        $this->assertDatabaseCount('stock_events', 1);
        $this->assertDatabaseCount('stock_movements', 1);
        $this->assertDatabaseCount('lots', 1);
        $this->assertDatabaseCount('request_results', 2);
    }

    public function test_shared_historical_opening_lot_remains_usable_after_its_catalog_entries_are_deactivated(): void
    {
        $saved = app(SaveOpeningBalance::class)->handle($this->actor, 'history-save', $this->input());
        app(PostOpeningBalance::class)->handle($this->actor, 'history-post', ['opening_balance_id' => $saved['document_id'], 'version' => 1]);
        $lot = Lot::sole();
        $this->product->update(['is_active' => false]);
        $this->supplier->update(['is_active' => false]);
        $other = Site::factory()->create();
        $this->actor->sites()->attach($other);
        $input = [...$this->input(), 'site_id' => $other->id, 'code' => 'OP-HISTORICAL',
            'lines' => [['lot_id' => $lot->id, 'condition' => 'HOLD', 'qty' => '3']]];
        $second = app(SaveOpeningBalance::class)->handle($this->actor, 'shared-save', $input);
        app(PostOpeningBalance::class)->handle($this->actor, 'shared-post', ['opening_balance_id' => $second['document_id'], 'version' => 1]);
        $this->assertSame('6.000', $lot->fresh()->original_qty);
        $this->assertSame('READY_TO_OPERATE', $other->fresh()->opening_status);
        $this->assertDatabaseCount('lots', 1);
        $this->assertDatabaseCount('stock_events', 2);
        $this->assertDatabaseCount('stock_balances', 2);
    }

    /** @return array<string, mixed> */
    private function input(): array
    {
        return ['site_id' => $this->site->id, 'code' => 'OP-CATALOG', 'opening_at' => '2026-12-01T16:00:00Z',
            'counted_total_qty' => '3', 'count_confirmed' => true,
            'lines' => [['lot_code' => 'LOT-CATALOG', 'product_id' => $this->product->id, 'supplier_id' => $this->supplier->id,
                'condition' => 'SELLABLE', 'qty' => '3', 'fifo_estimation_reason' => 'Chưa xác định ngày nhận gốc.']]];
    }

    private function assertNoStock(): void
    {
        foreach (['lots', 'lot_cost_versions', 'opening_balance_lines', 'stock_events', 'stock_movements', 'stock_balances', 'stock_locations'] as $table) {
            $this->assertDatabaseCount($table, 0);
        }
    }
}
