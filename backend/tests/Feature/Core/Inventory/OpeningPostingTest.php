<?php

namespace Tests\Feature\Core\Inventory;

use App\Models\Lot;
use App\Models\OpeningBalance;
use App\Models\Product;
use App\Models\Role;
use App\Models\Site;
use App\Models\StockBalance;
use App\Models\StockMovement;
use App\Models\User;
use App\Modules\Inventory\Actions\PostOpeningBalance;
use App\Modules\Inventory\Actions\SaveOpeningBalance;
use App\Support\Clock\Clock;
use App\Support\Database\TestDatabaseGuard;
use App\Support\Errors\DomainError;
use Database\Seeders\PermissionSeeder;
use DateTimeImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\Event;
use RuntimeException;
use Tests\Support\UsesCommittedTransferDatabase;

class OpeningPostingTest extends TestCase
{
    use DatabaseMigrations, UsesCommittedTransferDatabase {
        UsesCommittedTransferDatabase::runDatabaseMigrations insteadof DatabaseMigrations;
    }

    private User $actor;

    private Site $site;

    private Product $product;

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

    private function draft(string $code, array $overrides = []): OpeningBalance
    {
        $result = app(SaveOpeningBalance::class)->handle($this->actor, 'save-'.$code, [
            'site_id' => $this->site->id, 'code' => $code, 'opening_at' => '2026-12-01T16:00:00Z',
            'counted_total_qty' => '4.250', 'count_confirmed' => true, 'notes' => null,
            'lines' => [['lot_code' => 'LOT-'.$code, 'product_id' => $this->product->id, 'condition' => 'SELLABLE', 'qty' => '4.250', 'fifo_estimation_reason' => 'Chưa xác định ngày nhận gốc.']],
            ...$overrides,
        ]);

        return OpeningBalance::findOrFail($result['document_id']);
    }

    private function postOpening(OpeningBalance $document, ?string $key = null): array
    {
        return app(PostOpeningBalance::class)->handle($this->actor, $key ?? 'post-'.$document->code, ['opening_balance_id' => $document->id, 'version' => 1]);
    }

    public function test_post_records_exact_stock_and_readiness_atomically_without_requiring_a_shift(): void
    {
        $document = $this->draft('OP-FIRST');
        $result = $this->postOpening($document);
        $this->assertSame('POSTED', $document->fresh()->status);
        $this->assertSame(2, $result['version']);
        $this->assertSame('4.250', $result['total_qty']);
        $this->assertSame('READY_TO_OPERATE', $this->site->fresh()->opening_status);
        $this->assertSame('2026-12-02 10:00:00.123456', $this->site->fresh()->ready_at->format('Y-m-d H:i:s.u'));
        $this->assertSame('4.250', StockBalance::sole()->qty);
        $this->assertSame('4.250', StockMovement::sole()->qty_delta);
        $this->assertNull(StockMovement::sole()->shift_id);
        $this->assertNull(StockMovement::sole()->business_period_id);
        $this->assertSame('4.250', Lot::sole()->original_qty);
        $this->assertSame('PENDING', Lot::sole()->cost_status);
        $this->assertNull(Lot::sole()->current_cost_version_id);
        $this->assertDatabaseCount('stock_events', 1);
        $this->assertDatabaseCount('opening_balance_lines', 1);
        $this->assertDatabaseCount('shifts', 0);
        $this->assertArrayNotHasKey('unit_cost', $result);
    }

    public function test_zero_opening_posts_one_source_event_and_no_zero_movements_or_balances(): void
    {
        $document = $this->draft('OP-ZERO', ['lines' => [], 'counted_total_qty' => '0']);
        $result = $this->postOpening($document);
        $this->assertSame('0.000', $result['total_qty']);
        $this->assertSame('READY_TO_OPERATE', $this->site->fresh()->opening_status);
        $this->assertDatabaseCount('stock_events', 1);
        $this->assertDatabaseCount('stock_movements', 0);
        $this->assertDatabaseCount('stock_balances', 0);
        $this->assertDatabaseCount('lots', 0);
    }

    public function test_known_cost_and_original_date_are_snapshotted_once_for_both_conditions_of_one_lot(): void
    {
        $line = ['lot_code' => 'SHARED-CONDITIONS', 'product_id' => $this->product->id, 'condition' => 'SELLABLE', 'qty' => '1.250',
            'origin_received_at' => '2026-12-01T08:00:00+07:00', 'unit_cost' => '10000.5'];
        $document = $this->draft('OP-COST', ['lines' => [$line, [...$line, 'condition' => 'HOLD', 'qty' => '3']]]);
        $this->postOpening($document);
        $lot = Lot::sole();
        $this->assertSame('4.250', $lot->original_qty);
        $this->assertFalse($lot->fifo_date_estimated);
        $this->assertSame('2026-12-01 01:00:00.000000', $lot->fifo_at->format('Y-m-d H:i:s.u'));
        $this->assertSame('2026-12-01', $lot->received_local_date->format('Y-m-d'));
        $this->assertSame('KNOWN', $lot->cost_status);
        $this->assertSame('10000.5000', $lot->currentCostVersion->unit_cost);
        $this->assertDatabaseCount('lot_cost_versions', 1);
        $this->assertDatabaseCount('opening_balance_lines', 2);
        $this->assertDatabaseCount('stock_movements', 2);
        $this->assertSame(['10000.5000', '10000.5000'], $document->lines()->orderBy('line_no')->pluck('unit_cost')->all());
    }

    public function test_post_replay_ignores_ready_state_and_new_key_cannot_post_the_same_source_twice(): void
    {
        $document = $this->draft('OP-REPLAY');
        $first = $this->postOpening($document);
        $replay = $this->postOpening($document);
        ksort($first);
        ksort($replay);
        $this->assertSame($first, $replay);
        try {
            $this->postOpening($document, 'post-different-key');
            $this->fail('A ready site must not post another opening.');
        } catch (DomainError $error) {
            $this->assertSame('OPENING_NOT_ALLOWED', $error->errorCode);
        }
        $this->assertDatabaseCount('stock_events', 1);
        $this->assertDatabaseCount('stock_movements', 1);
        $this->assertDatabaseCount('request_results', 2);
    }

    public function test_unconfirmed_or_mismatched_count_never_creates_lots_or_marks_site_ready(): void
    {
        foreach ([
            ['count_confirmed' => false], ['counted_total_qty' => null], ['counted_total_qty' => '4.249'],
        ] as $index => $invalid) {
            $document = $this->draft('OP-BAD-'.$index, $invalid);
            try {
                $this->postOpening($document);
                $this->fail('The measured total must be explicitly confirmed and match every line.');
            } catch (DomainError $error) {
                $this->assertSame('OPENING_COUNT_NOT_CONFIRMED', $error->errorCode);
            }
            $this->assertSame('DRAFT', $document->fresh()->status);
        }
        $this->assertDatabaseCount('stock_events', 0);
        $this->assertDatabaseCount('lots', 0);
        $this->assertDatabaseCount('request_results', 3);
        $this->assertSame('OPENING_IN_PROGRESS', $this->site->fresh()->opening_status);
    }

    public function test_replay_needs_current_read_permission_after_write_permission_is_revoked(): void
    {
        $document = $this->draft('OP-READ-REPLAY');
        $first = $this->postOpening($document);
        $role = $this->actor->roles()->sole();
        $role->permissions()->where('code', 'opening-balances.manage')->get()->each(fn ($permission) => $role->permissions()->detach($permission));
        $this->assertSame($first['document_id'], $this->postOpening($document)['document_id']);
        try {
            $this->postOpening($document, 'new-key-without-write');
            $this->fail('Read permission does not allow a new posting.');
        } catch (AuthorizationException) {
            $this->assertDatabaseCount('stock_events', 1);
        }
        $role->permissions()->where('code', 'stock.view')->get()->each(fn ($permission) => $role->permissions()->detach($permission));
        try {
            $this->postOpening($document);
            $this->fail('Old results require current read permission.');
        } catch (AuthorizationException) {
            $this->assertDatabaseCount('request_results', 2);
        }
    }

    public function test_error_after_movement_insert_rolls_back_source_lots_stock_result_and_readiness(): void
    {
        $document = $this->draft('OP-ROLLBACK');
        $eventName = 'eloquent.created: '.StockMovement::class;
        Event::listen($eventName, function (): void {
            throw new RuntimeException('Injected failure after stock movement insert.');
        });
        try {
            $this->postOpening($document);
            $this->fail('Injected write failure must escape the whole command.');
        } catch (RuntimeException $error) {
            $this->assertStringContainsString('Injected failure', $error->getMessage());
        } finally {
            Event::forget($eventName);
        }
        $this->assertSame('DRAFT', $document->fresh()->status);
        $this->assertSame('OPENING_IN_PROGRESS', $this->site->fresh()->opening_status);
        $this->assertNull($this->site->fresh()->ready_at);
        foreach (['lots', 'lot_cost_versions', 'opening_balance_lines', 'stock_events', 'stock_movements', 'stock_balances', 'stock_locations'] as $table) {
            $this->assertDatabaseCount($table, 0);
        }
        $this->assertDatabaseCount('request_results', 1);
    }

    public function test_two_sites_share_the_original_lot_and_fifo_without_creating_another_origin(): void
    {
        $first = $this->draft('OP-A');
        $this->postOpening($first);
        $lot = Lot::sole();
        $fifo = $lot->fifo_at->format('c');
        $other = Site::factory()->create();
        $this->actor->sites()->attach($other);
        $second = $this->draft('OP-B', ['site_id' => $other->id, 'counted_total_qty' => '2',
            'lines' => [['lot_id' => $lot->id, 'condition' => 'HOLD', 'qty' => '2']]]);
        $this->postOpening($second);
        $this->assertDatabaseCount('lots', 1);
        $this->assertSame($first->id, $lot->fresh()->opening_balance_id);
        $this->assertSame('6.250', $lot->fresh()->original_qty);
        $this->assertSame($fifo, $lot->fresh()->fifo_at->format('c'));
        $this->assertSame(['2.000', '4.250'], StockBalance::orderBy('qty')->pluck('qty')->all());
        $this->assertDatabaseCount('stock_events', 2);
        $this->assertSame('READY_TO_OPERATE', $other->fresh()->opening_status);
    }

    public function test_shared_lot_requires_current_access_to_its_original_site_and_denial_rolls_back(): void
    {
        $this->postOpening($this->draft('OP-PRIVATE-A'));
        $lot = Lot::sole();
        $other = Site::factory()->create();
        $this->actor->sites()->attach($other);
        $second = $this->draft('OP-PRIVATE-B', ['site_id' => $other->id, 'counted_total_qty' => '2',
            'lines' => [['lot_id' => $lot->id, 'condition' => 'SELLABLE', 'qty' => '2']]]);
        $this->actor->sites()->detach($this->site);
        try {
            $this->postOpening($second);
            $this->fail('Shared lot origin must still be visible.');
        } catch (AuthorizationException) {
            $this->assertSame('DRAFT', $second->fresh()->status);
        }
        $this->assertSame('4.250', $lot->fresh()->original_qty);
        $this->assertSame('OPENING_IN_PROGRESS', $other->fresh()->opening_status);
        $this->assertDatabaseCount('stock_events', 1);
    }
}
