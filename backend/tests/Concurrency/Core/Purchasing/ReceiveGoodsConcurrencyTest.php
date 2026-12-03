<?php

namespace Tests\Concurrency\Core\Purchasing;

use App\Models\AuditLog;
use App\Models\GoodsReceipt;
use App\Models\GoodsReceiptLine;
use App\Models\Lot;
use App\Models\NotificationEvent;
use App\Models\PurchasePlan;
use App\Models\PurchasePlanLine;
use App\Models\RequestResult;
use App\Models\Role;
use App\Models\Shift;
use App\Models\Site;
use App\Models\StockBalance;
use App\Models\StockEvent;
use App\Models\StockMovement;
use App\Models\User;
use App\Support\Clock\Clock;
use App\Support\Database\TestDatabaseGuard;
use Database\Seeders\PermissionSeeder;
use DateTimeImmutable;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\Artisan;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\UsesGuardedDatabaseMigrations;
use Tests\Unit\Shared\FrozenClock;

class ReceiveGoodsConcurrencyTest extends TestCase
{
    use DatabaseMigrations, UsesGuardedDatabaseMigrations {
        UsesGuardedDatabaseMigrations::runDatabaseMigrations insteadof DatabaseMigrations;
    }

    private User $actor;

    private Site $site;

    private Shift $shift;

    private PurchasePlan $plan;

    private PurchasePlanLine $line;

    protected function beforeRefreshingDatabase(): void
    {
        app(TestDatabaseGuard::class)->assertSafe();
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(PermissionSeeder::class);
        app()->instance(Clock::class, new FrozenClock(new DateTimeImmutable('2026-12-02T18:00:00.123456Z')));
        $this->actor = User::factory()->create();
        $this->actor->roles()->attach(Role::query()->where('code', 'manager')->sole());
        $this->site = Site::factory()->create(['opening_status' => 'READY_TO_OPERATE', 'ready_at' => app(Clock::class)->now()]);
        $this->actor->sites()->attach($this->site);
        $this->shift = Shift::factory()->create(['site_id' => $this->site->id]);
        $this->plan = PurchasePlan::factory()->sent()->create(['site_id' => $this->site->id, 'version' => 1]);
        $this->line = PurchasePlanLine::factory()->create(['purchase_plan_id' => $this->plan->id, 'planned_qty' => '100.000']);
    }

    public function test_same_key_receiving_96_waits_for_commit_then_returns_the_same_receipt_without_duplicate_stock_or_outbox(): void
    {
        $outcomes = $this->race('same_key');
        $first = $outcomes['a']['result'];
        $replay = $outcomes['b']['result'];
        ksort($first);
        ksort($replay);
        $this->assertSame($first, $replay);
        $this->assertSame('POSTED', $first['status']);
        $this->assertSame('PARTIAL', $first['plan_status']);
        $this->assertSame('96.000', $first['total_qty']);
        $this->assertSame(2, $first['plan_version']);
        $this->assertReceiptStock();
        $this->assertCommittedKey('race-purchasing-same_key');
        $this->assertReconciles();
    }

    public function test_different_keys_with_the_same_plan_version_recheck_after_wait_and_cannot_receive_96_twice(): void
    {
        $outcomes = $this->race('different_keys');
        $this->assertSame('POSTED', $outcomes['a']['result']['status']);
        $this->assertSame('PURCHASE_PLAN_VERSION_CONFLICT', $outcomes['b']['error_code']);
        $this->assertSame(409, $outcomes['b']['status']);
        $this->assertSame(2, $outcomes['b']['details']['current_version']);
        $this->assertSame(2, $outcomes['b']['site_read']['plan_version']);
        $this->assertSame('PARTIAL', $outcomes['b']['site_read']['plan_status']);
        $this->assertSame(1, $outcomes['b']['site_read']['receipts']);
        $this->assertReceiptStock();
        $this->assertCommittedKey('race-purchasing-different_keys-a');
        $this->assertRolledBackKey('race-purchasing-different_keys-b');
        $this->assertReconciles();
    }

    #[DataProvider('closeRaceOrder')]
    public function test_receive_and_close_short_serialize_the_plan_without_erasing_received_quantities(string $scenario, bool $receiveWins): void
    {
        $outcomes = $this->race($scenario);
        $this->assertSame('PURCHASE_PLAN_VERSION_CONFLICT', $outcomes['b']['error_code']);
        $this->assertSame(2, $outcomes['b']['details']['current_version']);
        $this->assertSame(2, $outcomes['b']['site_read']['plan_version']);
        $this->assertSame(2, $this->plan->fresh()->version);
        if ($receiveWins) {
            $this->assertSame('POSTED', $outcomes['a']['result']['status']);
            $this->assertReceiptStock();
            $this->assertNull($this->plan->fresh()->closed_at);
            $this->assertSame('PARTIAL', $this->plan->fresh()->status);
        } else {
            $this->assertSame('CLOSED_SHORT', $outcomes['a']['result']['status']);
            $this->assertSame('CLOSED_SHORT', $this->plan->fresh()->status);
            $this->assertNotNull($this->plan->fresh()->closed_at);
            $this->assertSame('0.000', $this->line->fresh()->received_qty);
            $this->assertNoReceiptStockOrOutbox();
        }
        $this->assertCommittedKey('race-purchasing-'.$scenario.'-a');
        $this->assertRolledBackKey('race-purchasing-'.$scenario.'-b');
        $this->assertReconciles();
    }

    public static function closeRaceOrder(): array
    {
        return ['receive holds site first' => ['receive_then_close', true], 'close-short holds site first' => ['close_then_receive', false]];
    }

    public function test_waiting_receipt_rechecks_counting_shift_after_site_lock_is_released_without_creating_partial_stock(): void
    {
        $outcomes = $this->race('counting_then_receive');
        $this->assertSame('COUNTING', $outcomes['a']['result']['status']);
        $this->assertTrue($outcomes['a']['result']['test_fixture_transition']);
        $this->assertSame('SHIFT_CHANGED', $outcomes['b']['error_code']);
        $this->assertSame(409, $outcomes['b']['status']);
        $this->assertSame('COUNTING', $outcomes['b']['site_read']['shift_status']);
        $this->assertSame('COUNTING', $this->shift->fresh()->status);
        $this->assertSame('SENT', $this->plan->fresh()->status);
        $this->assertSame(1, $this->plan->fresh()->version);
        $this->assertSame('0.000', $this->line->fresh()->received_qty);
        $this->assertNoReceiptStockOrOutbox();
        $this->assertRolledBackKey('race-purchasing-counting_then_receive-b');
        $this->assertSame(0, RequestResult::count());
        $this->assertSame(0, AuditLog::count());
        $this->assertReconciles();
    }

    private function race(string $scenario): array
    {
        $outcomes = (new PurchasingProcessHarness)->run($scenario, ['actor_id' => $this->actor->id, 'site_id' => $this->site->id,
            'shift_id' => $this->shift->id, 'plan_id' => $this->plan->id, 'input' => ['site_id' => $this->site->id, 'expected_shift_id' => $this->shift->id,
                'version' => 1, 'lines' => [['purchase_plan_line_id' => $this->line->id, 'accepted_qty' => '96']], 'attachment_ids' => []]]);
        $this->assertNotSame($outcomes['a']['connection_id'], $outcomes['b']['connection_id']);
        $this->assertSame($outcomes['b']['connection_id'], $outcomes['a']['contention']['connection_id']);
        $this->assertContains($outcomes['a']['contention']['wait_kind'], $scenario === 'same_key' ? ['request-key'] : ['site-foreign-key', 'site-select']);
        $this->assertStringContainsString('for update', $outcomes['a']['initial']['sql']);
        $this->assertStringContainsString('sites', $outcomes['a']['initial']['sql']);
        $this->assertSame('SENT', $outcomes['a']['initial']['plan_status']);
        $this->assertSame(1, $outcomes['a']['initial']['plan_version']);
        $this->assertSame('OPEN', $outcomes['a']['initial']['shift_status']);
        $this->assertSame(0, $outcomes['a']['initial']['receipts']);
        if ($scenario !== 'same_key') {
            $this->assertStringContainsString('for update', $outcomes['b']['site_read']['sql']);
            $this->assertStringContainsString('sites', $outcomes['b']['site_read']['sql']);
        }
        foreach ($outcomes as $outcome) {
            $this->assertSame(config('crm.schema_profile'), $outcome['schema_profile']);
            $this->assertSame(app(Clock::class)->now()->format('Y-m-d\TH:i:s.uP'), $outcome['clock_now']);
            $this->assertSame('READ-COMMITTED', $outcome['isolation']);
            $this->assertSame(0, $outcome['transaction_level']);
        }

        return $outcomes;
    }

    private function assertReceiptStock(): void
    {
        $this->assertSame(1, GoodsReceipt::count());
        $this->assertSame('96.000', GoodsReceipt::sole()->total_qty);
        $this->assertSame($this->shift->id, GoodsReceipt::sole()->shift_id);
        $this->assertSame('96.000', GoodsReceiptLine::sole()->accepted_qty);
        $this->assertSame(1, Lot::count());
        $this->assertSame('96.000', Lot::sole()->original_qty);
        $this->assertSame(GoodsReceiptLine::sole()->id, Lot::sole()->origin_receipt_line_id);
        $this->assertSame(1, StockEvent::count());
        $this->assertSame(GoodsReceipt::sole()->id, StockEvent::sole()->source_document_id);
        $this->assertSame('SUPPLIER_RECEIPT', StockEvent::sole()->type);
        $this->assertSame('96.000', StockMovement::sole()->qty_delta);
        $this->assertSame('96.000', StockBalance::sole()->qty);
        $this->assertSame('SELLABLE', StockBalance::sole()->condition);
        $this->assertSame(1, StockBalance::sole()->version);
        $this->assertSame('100.000', $this->line->fresh()->planned_qty);
        $this->assertSame('96.000', $this->line->fresh()->received_qty);
        $this->assertSame('PARTIAL', $this->plan->fresh()->status);
        $this->assertSame(2, $this->plan->fresh()->version);
        $this->assertSame(1, NotificationEvent::count());
        $this->assertSame('goods-receipt.discrepancy', NotificationEvent::sole()->type);
        $this->assertSame(['id' => GoodsReceipt::sole()->id, 'version' => 1], NotificationEvent::sole()->source_ref);
    }

    private function assertNoReceiptStockOrOutbox(): void
    {
        foreach (['goods_receipts', 'goods_receipt_lines', 'lots', 'stock_events', 'stock_movements', 'stock_balances', 'notification_events'] as $table) {
            $this->assertDatabaseCount($table, 0);
        }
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

    private function assertReconciles(): void
    {
        $this->assertSame(0, Artisan::call('crm:reconcile-inventory'));
        $this->assertStringContainsString('Kho khớp sổ', Artisan::output());
    }
}
