<?php

namespace Tests\Concurrency\Core\Inventory;

use App\Models\AuditLog;
use App\Models\BusinessPeriod;
use App\Models\Lot;
use App\Models\OpeningBalance;
use App\Models\OpeningBalanceLine;
use App\Models\Product;
use App\Models\RequestResult;
use App\Models\Role;
use App\Models\Shift;
use App\Models\Site;
use App\Models\StockBalance;
use App\Models\StockEvent;
use App\Models\StockMovement;
use App\Models\User;
use App\Modules\Inventory\Actions\SaveOpeningBalance;
use App\Modules\Shifts\Actions\ActivateBusinessPeriod;
use App\Modules\Shifts\Actions\CreateBusinessPeriod;
use App\Support\Database\TestDatabaseGuard;
use Database\Seeders\PermissionSeeder;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Foundation\Testing\TestCase;
use Tests\Support\UsesGuardedDatabaseMigrations;

class OpeningConcurrencyTest extends TestCase
{
    use DatabaseMigrations, UsesGuardedDatabaseMigrations {
        UsesGuardedDatabaseMigrations::runDatabaseMigrations insteadof DatabaseMigrations;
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
        $this->site = Site::factory()->create();
        $this->actor = User::factory()->create();
        $this->actor->roles()->attach(Role::query()->where('code', 'manager')->sole());
        $this->actor->sites()->attach($this->site);
        $this->product = Product::factory()->create();
    }

    public function test_two_drafts_with_different_keys_cannot_both_post_the_same_site(): void
    {
        $first = $this->draft('FIRST');
        $second = $this->draft('SECOND', '9.125');
        $outcomes = $this->race('two_drafts', $first, second: $second);
        $this->assertSame('POSTED', $outcomes['a']['result']['status']);
        $this->assertSame('OPENING_NOT_ALLOWED', $outcomes['b']['error_code']);
        $this->assertSame('POSTED', $first->fresh()->status);
        $this->assertSame('DRAFT', $second->fresh()->status);
        $this->assertSame(1, $second->fresh()->version);
        $this->assertSame(1, OpeningBalance::query()->where('status', 'POSTED')->count());
        $this->assertExactOpening($first);
        $this->assertSame(0, OpeningBalanceLine::query()->where('opening_balance_id', $second->id)->count());
        $this->assertCommittedKey('race-inventory-two_drafts-a', 2);
        $this->assertRolledBackKey('race-inventory-two_drafts-b');
        $this->assertSame(0, Shift::count());
    }

    public function test_open_shift_waits_for_opening_commit_and_reads_ready_state_under_the_same_site_lock(): void
    {
        $period = $this->activePeriod();
        $document = $this->draft('POST-BEFORE-OPEN');
        $outcomes = $this->race('post_then_open', $document, $period);
        $this->assertSame('OPENING_IN_PROGRESS', $outcomes['a']['initial']['opening_status']);
        $this->assertSame('DRAFT', $outcomes['a']['initial']['document_status']);
        $this->assertSame(0, $outcomes['a']['initial']['events']);
        $this->assertSame(0, $outcomes['a']['initial']['balances']);
        $this->assertSame('POSTED', $outcomes['a']['result']['status']);
        $this->assertTrue($outcomes['b']['calendar_locked']);
        $this->assertTrue($outcomes['b']['site_read']['calendar_locked']);
        $this->assertSame('READY_TO_OPERATE', $outcomes['b']['site_read']['opening_status']);
        $this->assertSame('POSTED', $outcomes['b']['site_read']['document_status']);
        $this->assertSame(1, $outcomes['b']['site_read']['events']);
        $this->assertSame(1, $outcomes['b']['site_read']['balances']);
        $this->assertSame('OPEN', $outcomes['b']['result']['status']);
        $this->assertSame('READY_TO_OPERATE', $outcomes['b']['final_opening_status']);
        $this->assertSame(1, $outcomes['b']['final_events']);
        $this->assertSame(1, $outcomes['b']['final_balances']);
        $this->assertExactOpening($document);
        $this->assertSame($period->id, Shift::sole()->business_period_id);
        $this->assertSame($this->site->id, Shift::sole()->site_id);
        $this->assertCommittedKey('race-inventory-post_then_open-a', 2);
        $this->assertCommittedKey('race-inventory-post_then_open-b', 2);
    }

    public function test_open_shift_rejects_in_progress_site_then_waiting_opening_can_commit_cleanly(): void
    {
        $period = $this->activePeriod();
        $document = $this->draft('OPEN-BEFORE-POST');
        $this->assertSame('OPENING_IN_PROGRESS', $this->site->fresh()->opening_status);
        $outcomes = $this->race('open_then_post', $document, $period);
        $this->assertTrue($outcomes['a']['calendar_locked']);
        $this->assertSame('OPENING_IN_PROGRESS', $outcomes['a']['initial']['opening_status']);
        $this->assertSame('SITE_NOT_READY', $outcomes['a']['error_code']);
        $this->assertSame('POSTED', $outcomes['b']['result']['status']);
        $this->assertSame(0, Shift::count());
        $this->assertExactOpening($document);
        $this->assertRolledBackKey('race-inventory-open_then_post-a');
        $this->assertCommittedKey('race-inventory-open_then_post-b', 2);
    }

    public function test_same_key_waits_for_uncommitted_request_insert_then_replays_one_opening(): void
    {
        $document = $this->draft('SAME-KEY');
        $outcomes = $this->race('same_key', $document);
        $first = $outcomes['a']['result'];
        $replay = $outcomes['b']['result'];
        ksort($first);
        ksort($replay);
        $this->assertSame($first, $replay);
        $this->assertSame('POSTED', $first['status']);
        $this->assertExactOpening($document);
        $this->assertCommittedKey('race-inventory-same_key', 2);
    }

    private function draftInput(string $code, string $qty = '4.250'): array
    {
        return ['site_id' => $this->site->id, 'code' => 'RACE-'.$code, 'opening_at' => '2026-12-01T16:00:00Z',
            'counted_total_qty' => $qty, 'count_confirmed' => true, 'notes' => null,
            'lines' => [['lot_code' => 'LOT-'.$code, 'product_id' => $this->product->id, 'condition' => 'SELLABLE', 'qty' => $qty,
                'fifo_estimation_reason' => 'Không có chứng từ nhận gốc khi chuyển tồn đầu.']]];
    }

    private function draft(string $code, string $qty = '4.250'): OpeningBalance
    {
        $result = app(SaveOpeningBalance::class)->handle($this->actor, 'draft-'.$code, $this->draftInput($code, $qty));

        return OpeningBalance::query()->findOrFail($result['document_id']);
    }

    private function activePeriod(): BusinessPeriod
    {
        $created = app(CreateBusinessPeriod::class)->handle($this->actor, 'race-period-create', ['start_date' => '2026-12-02', 'end_date' => '2026-12-03']);
        app(ActivateBusinessPeriod::class)->handle($this->actor, 'race-period-activate', ['business_period_id' => $created['document_id'], 'version' => 1]);

        return BusinessPeriod::query()->findOrFail($created['document_id']);
    }

    private function race(string $scenario, OpeningBalance $first, ?BusinessPeriod $period = null, ?OpeningBalance $second = null): array
    {
        $outcomes = (new InventoryProcessHarness)->run($scenario, ['actor_id' => $this->actor->id, 'site_id' => $this->site->id,
            'first_draft_id' => $first->id, 'second_draft_id' => $second?->id, 'period_id' => $period?->id]);
        $this->assertNotSame($outcomes['a']['connection_id'], $outcomes['b']['connection_id']);
        $this->assertSame($outcomes['b']['connection_id'], $outcomes['a']['contention']['connection_id']);
        $this->assertStringContainsString('request_results', $outcomes['a']['contention']['sql']);
        $this->assertSame($scenario === 'same_key' ? 'request-key' : 'site-foreign-key', $outcomes['a']['contention']['wait_kind']);
        $this->assertStringContainsString('sites', $outcomes['a']['initial']['sql']);
        $this->assertStringContainsString('for update', $outcomes['a']['initial']['sql']);
        if ($scenario !== 'same_key') {
            $this->assertStringContainsString('sites', $outcomes['b']['site_read']['sql']);
            $this->assertStringContainsString('for update', $outcomes['b']['site_read']['sql']);
        }
        foreach ($outcomes as $outcome) {
            $this->assertSame(config('crm.schema_profile'), $outcome['schema_profile']);
            $this->assertSame(0, $outcome['transaction_level']);
        }

        return $outcomes;
    }

    private function assertExactOpening(OpeningBalance $document): void
    {
        $this->assertSame('POSTED', $document->fresh()->status);
        $this->assertSame('READY_TO_OPERATE', $this->site->fresh()->opening_status);
        $this->assertSame(1, StockEvent::count());
        $this->assertSame($document->id, StockEvent::sole()->source_document_id);
        $this->assertSame('4.250', StockMovement::sole()->qty_delta);
        $this->assertSame('4.250', StockBalance::sole()->qty);
        $this->assertSame(1, StockBalance::sole()->version);
        $this->assertSame('4.250', Lot::sole()->original_qty);
        $this->assertSame($document->id, Lot::sole()->opening_balance_id);
        $this->assertSame('4.250', OpeningBalanceLine::sole()->qty);
    }

    private function assertCommittedKey(string $key, int $auditCount): void
    {
        $this->assertSame(1, RequestResult::query()->where('request_key', $key)->count());
        $this->assertSame($auditCount, AuditLog::query()->where('request_key', $key)->count());
    }

    private function assertRolledBackKey(string $key): void
    {
        $this->assertSame(0, RequestResult::query()->where('request_key', $key)->count());
        $this->assertSame(0, AuditLog::query()->where('request_key', $key)->count());
    }
}
