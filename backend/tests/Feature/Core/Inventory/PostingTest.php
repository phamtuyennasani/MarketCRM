<?php

namespace Tests\Feature\Core\Inventory;

use App\Models\OpeningBalance;
use App\Models\OpeningBalanceLine;
use App\Models\Shift;
use App\Models\Site;
use App\Models\StockBalance;
use App\Models\StockEvent;
use App\Models\StockLocation;
use App\Models\StockMovement;
use App\Modules\Inventory\Actions\PostStockEvent;
use App\Support\Clock\Clock;
use App\Support\Errors\DomainError;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use LogicException;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\Unit\Shared\FrozenClock;

class PostingTest extends InventoryPostingTestCase
{
    public function test_posting_requires_callers_outer_transaction(): void
    {
        $fixture = $this->openingFixture();
        $this->expectException(LogicException::class);
        app(PostStockEvent::class)->post($fixture['actor'], 'OPENING', 'OPENING', $fixture['source']->id, 'outer-required', $fixture['lines']);
    }

    public function test_opening_records_exact_signed_ledger_balances_versions_and_microsecond_clock_atomically(): void
    {
        $fixture = $this->openingFixture(['SELLABLE' => '12.350', 'HOLD' => '0.125']);
        $this->app->instance(Clock::class, new FrozenClock(new \DateTimeImmutable('2026-12-02T01:02:03.456789Z')));
        $event = DB::transaction(fn () => app(PostStockEvent::class)->post($fixture['actor'], 'OPENING', 'OPENING', $fixture['source']->id, 'opening-once', $fixture['lines']));
        $this->assertSame(1, StockEvent::count());
        $this->assertSame(hash('sha256', 'OPENING|opening-once'), $event->idempotency_key);
        $this->assertSame('2026-12-02 01:02:03.456789', $event->posted_at->format('Y-m-d H:i:s.u'));
        $this->assertSame(['12.350', '0.125'], StockMovement::orderBy('line_no')->pluck('qty_delta')->all());
        $this->assertSame(['12.350', '0.125'], StockBalance::orderByDesc('condition')->pluck('qty')->all());
        $this->assertSame([1, 1], StockBalance::pluck('version')->all());
        $this->assertSame(0, DB::transactionLevel());
    }

    public function test_zero_opening_has_one_source_event_without_zero_movements_or_balances(): void
    {
        $site = Site::factory()->create();
        $actor = $this->postingActor([$site]);
        $source = OpeningBalance::factory()->posted()->create(['site_id' => $site->id, 'created_by' => $actor->id, 'posted_by' => $actor->id]);
        DB::transaction(fn () => app(PostStockEvent::class)->post($actor, 'OPENING', 'OPENING', $source->id, 'zero-opening', []));
        $this->assertSame(1, StockEvent::count());
        $this->assertSame(0, StockMovement::count());
        $this->assertSame(0, StockBalance::count());
    }

    #[DataProvider('invalidQuantities')]
    public function test_inexact_float_zero_or_overflow_quantity_never_creates_stock(mixed $quantity): void
    {
        $fixture = $this->openingFixture();
        $lines = $fixture['lines'];
        $lines[0]['qty_delta'] = $quantity;
        try {
            DB::transaction(fn () => app(PostStockEvent::class)->post($fixture['actor'], 'OPENING', 'OPENING', $fixture['source']->id, 'bad-quantity', $lines));
            $this->fail('Invalid quantities must be rejected without rounding.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('lines.0.qty_delta', $exception->errors());
        }
        $this->assertSame(0, StockEvent::count());
        $this->assertSame(0, StockBalance::count());
    }

    public static function invalidQuantities(): array
    {
        return ['float' => [1.25], 'integer' => [1], 'excess precision' => ['1.0000'], 'overflow' => ['1000000000000000.000'], 'zero' => ['0.000']];
    }

    public function test_opening_source_rejects_changed_quantities_missing_lines_wrong_location_and_unsupported_source(): void
    {
        $fixture = $this->openingFixture(['SELLABLE' => '5.000', 'HOLD' => '2.000']);
        $variants = [];
        $changed = $fixture['lines'];
        $changed[0]['qty_delta'] = '6.000';
        $variants[] = ['OPENING', $changed, 'STOCK_SOURCE_LINES_MISMATCH'];
        $variants[] = ['OPENING', [$fixture['lines'][0]], 'STOCK_SOURCE_LINES_MISMATCH'];
        $wrongLocation = $fixture['lines'];
        $wrongLocation[0]['location_id'] = StockLocation::factory()->create()->id;
        $variants[] = ['OPENING', $wrongLocation, 'STOCK_LINE_SCOPE_MISMATCH'];
        $variants[] = ['UNREGISTERED', $fixture['lines'], 'STOCK_SOURCE_UNSUPPORTED'];
        foreach ($variants as [$sourceType, $lines, $expected]) {
            try {
                DB::transaction(fn () => app(PostStockEvent::class)->post($fixture['actor'], 'OPENING', $sourceType, $fixture['source']->id, (string) Str::uuid(), $lines));
                $this->fail('A forged source must be rejected.');
            } catch (DomainError $exception) {
                $this->assertSame($expected, $exception->errorCode);
            }
        }
        $this->assertSame(0, StockEvent::count());
        $this->assertSame(0, StockMovement::count());
    }

    public function test_reusing_source_with_another_key_or_reusing_event_key_is_rejected_without_replay(): void
    {
        $fixture = $this->openingFixture();
        DB::transaction(fn () => app(PostStockEvent::class)->post($fixture['actor'], 'OPENING', 'OPENING', $fixture['source']->id, 'one-event', $fixture['lines']));
        foreach (['one-event' => 'STOCK_EVENT_KEY_CONFLICT', 'another-event' => 'STOCK_SOURCE_ALREADY_POSTED'] as $key => $code) {
            try {
                DB::transaction(fn () => app(PostStockEvent::class)->post($fixture['actor'], 'OPENING', 'OPENING', $fixture['source']->id, $key, $fixture['lines']));
                $this->fail('Only the outer command may replay a stored result.');
            } catch (DomainError $exception) {
                $this->assertSame($code, $exception->errorCode);
            }
        }
        $this->assertSame(1, StockEvent::count());
        $this->assertSame('12.350', StockBalance::sole()->qty);
    }

    public function test_exception_after_first_movement_rolls_back_header_ledger_and_balances_together(): void
    {
        $fixture = $this->openingFixture();
        $fixture['source']->update(['status' => 'DRAFT', 'posted_by' => null, 'posted_at' => null]);
        $event = 'eloquent.created: '.StockMovement::class;
        Event::listen($event, fn () => throw new RuntimeException('Injected stock persistence failure.'));
        try {
            DB::transaction(function () use ($fixture): void {
                $fixture['source']->update(['status' => 'POSTED', 'posted_by' => $fixture['actor']->id, 'posted_at' => app(Clock::class)->now()]);
                app(PostStockEvent::class)->post($fixture['actor'], 'OPENING', 'OPENING', $fixture['source']->id, 'rollback-stock', $fixture['lines']);
            });
            $this->fail('Persistence failure must escape to the transaction owner.');
        } catch (RuntimeException $exception) {
            $this->assertSame('Injected stock persistence failure.', $exception->getMessage());
        } finally {
            Event::forget($event);
        }
        $this->assertSame('DRAFT', $fixture['source']->fresh()->status);
        $this->assertSame(0, StockEvent::count());
        $this->assertSame(0, StockMovement::count());
        $this->assertSame(0, StockBalance::count());
    }

    public function test_registered_test_source_supports_signed_exits_but_checks_shift_identity_and_nonnegative_balance(): void
    {
        $fixture = $this->openingFixture(['SELLABLE' => '5.000']);
        DB::transaction(fn () => app(PostStockEvent::class)->post($fixture['actor'], 'OPENING', 'OPENING', $fixture['source']->id, 'initial', $fixture['lines']));
        $fixture['site']->update(['opening_status' => 'READY_TO_OPERATE']);
        $shift = Shift::factory()->create(['site_id' => $fixture['site']->id]);
        $line = [...$fixture['lines'][0], 'qty_delta' => '-1.250', 'shift_id' => $shift->id, 'business_period_id' => $shift->business_period_id];
        $id = $this->registerFixture([$fixture['site']->id], [$line]);
        DB::transaction(fn () => app(PostStockEvent::class)->post($fixture['actor'], 'ADJUSTMENT', 'FIXTURE', $id, 'signed-exit', [$line]));
        $this->assertSame('3.750', StockBalance::sole()->qty);
        $this->assertSame(2, StockBalance::sole()->version);
        $this->assertSame('-1.250', StockMovement::where('event_type', 'ADJUSTMENT')->sole()->qty_delta);
        $tooMuch = [...$line, 'qty_delta' => '-3.751'];
        $source = $this->registerFixture([$fixture['site']->id], [$tooMuch]);
        try {
            DB::transaction(fn () => app(PostStockEvent::class)->post($fixture['actor'], 'ADJUSTMENT', 'FIXTURE', $source, 'insufficient', [$tooMuch]));
            $this->fail('Stock must not become negative.');
        } catch (DomainError $exception) {
            $this->assertSame('STOCK_INSUFFICIENT', $exception->errorCode);
        }
        $shift->update(['status' => 'COUNTING']);
        $id = $this->registerFixture([$fixture['site']->id], [$line]);
        try {
            DB::transaction(fn () => app(PostStockEvent::class)->post($fixture['actor'], 'ADJUSTMENT', 'FIXTURE', $id, 'counting-blocks', [$line]));
            $this->fail('Counting must block stock posting.');
        } catch (DomainError $exception) {
            $this->assertSame('STOCK_SHIFT_INVALID', $exception->errorCode);
        }
        $this->assertSame('3.750', StockBalance::sole()->qty);
        $this->assertSame(2, StockEvent::count());
    }

    public function test_opening_shared_lot_at_second_site_requires_current_read_access_to_its_posted_origin(): void
    {
        $origin = $this->openingFixture(['SELLABLE' => '5.000']);
        DB::transaction(fn () => app(PostStockEvent::class)->post($origin['actor'], 'OPENING', 'OPENING', $origin['source']->id, 'origin-opening', $origin['lines']));
        $siteB = Site::factory()->create();
        $actor = $this->postingActor([$origin['site'], $siteB]);
        $source = OpeningBalance::factory()->posted()->create(['site_id' => $siteB->id, 'total_qty' => '2.500', 'counted_total_qty' => '2.500', 'created_by' => $actor->id, 'posted_by' => $actor->id]);
        OpeningBalanceLine::factory()->create(['opening_balance_id' => $source->id, 'lot_id' => $origin['lot']->id, 'qty' => '2.500']);
        $location = StockLocation::factory()->create(['site_id' => $siteB->id]);
        $line = [...$origin['lines'][0], 'site_id' => $siteB->id, 'location_id' => $location->id, 'qty_delta' => '2.500'];
        $actor->sites()->detach($origin['site']);
        try {
            DB::transaction(fn () => app(PostStockEvent::class)->post($actor, 'OPENING', 'OPENING', $source->id, 'shared-forbidden', [$line]));
            $this->fail('Shared lots cannot reveal sources outside current assignment.');
        } catch (AuthorizationException) {
            $this->assertSame(1, StockEvent::count());
        }
        $actor->sites()->attach($origin['site']);
        DB::transaction(fn () => app(PostStockEvent::class)->post($actor, 'OPENING', 'OPENING', $source->id, 'shared-opening', [$line]));
        $this->assertSame(2, StockBalance::where('lot_id', $origin['lot']->id)->count());
        $this->assertSame('2.500', StockBalance::where('location_id', $location->id)->sole()->qty);
        $this->assertSame('5.000', StockBalance::where('location_id', $origin['location']->id)->sole()->qty);
        $this->assertSame($origin['source']->id, $origin['lot']->fresh()->opening_balance_id);
        $this->assertSame('5.000', $origin['lot']->fresh()->original_qty, 'The opening action, not the ledger service, maintains original quantity.');
    }

    public function test_movement_rejects_wrong_period_wrong_site_missing_shift_and_inactive_or_unready_site(): void
    {
        $fixture = $this->openingFixture(['SELLABLE' => '5.000']);
        $fixture['site']->update(['opening_status' => 'READY_TO_OPERATE']);
        $shift = Shift::factory()->create(['site_id' => $fixture['site']->id]);
        $otherShift = Shift::factory()->create();
        $line = [...$fixture['lines'][0], 'qty_delta' => '1.000', 'shift_id' => $shift->id, 'business_period_id' => $shift->business_period_id];
        foreach ([
            [...$line, 'business_period_id' => (string) Str::uuid()],
            [...$line, 'shift_id' => $otherShift->id, 'business_period_id' => $otherShift->business_period_id],
            [...$line, 'shift_id' => null, 'business_period_id' => null],
        ] as $invalid) {
            $source = $this->registerFixture([$fixture['site']->id], [$invalid]);
            try {
                DB::transaction(fn () => app(PostStockEvent::class)->post($fixture['actor'], 'ADJUSTMENT', 'FIXTURE', $source, (string) Str::uuid(), [$invalid]));
                $this->fail('A movement requires the exact open shift and period.');
            } catch (DomainError $exception) {
                $this->assertSame('STOCK_SHIFT_INVALID', $exception->errorCode);
            }
        }
        $source = $this->registerFixture([$fixture['site']->id], [$line]);
        foreach ([['is_active' => false], ['is_active' => true, 'opening_status' => 'NOT_READY']] as $state) {
            $fixture['site']->update($state);
            try {
                DB::transaction(fn () => app(PostStockEvent::class)->post($fixture['actor'], 'ADJUSTMENT', 'FIXTURE', $source, (string) Str::uuid(), [$line]));
                $this->fail('Stock writes require an operational site.');
            } catch (DomainError $exception) {
                $this->assertSame('STOCK_SITE_NOT_READY', $exception->errorCode);
            }
        }
        $this->assertSame(0, StockEvent::count());
        $this->assertSame(0, StockMovement::count());
    }

    public function test_source_authorization_and_actor_activity_are_rechecked_before_any_stock_is_written(): void
    {
        $fixture = $this->openingFixture();
        $actor = $fixture['actor']->refresh();
        $actor->load('sites', 'roles.permissions');
        $actor->sites()->detach($fixture['site']);
        try {
            DB::transaction(fn () => app(PostStockEvent::class)->post($actor, 'OPENING', 'OPENING', $fixture['source']->id, 'revoked-site', $fixture['lines']));
            $this->fail('Previously loaded assignments cannot authorize a write.');
        } catch (AuthorizationException) {
            $this->assertSame(0, StockEvent::count());
        }
        $actor->sites()->attach($fixture['site']);
        $actor->newQuery()->whereKey($actor->id)->update(['is_active' => false]);
        $this->assertTrue($actor->is_active);
        try {
            DB::transaction(fn () => app(PostStockEvent::class)->post($actor, 'OPENING', 'OPENING', $fixture['source']->id, 'revoked-actor', $fixture['lines']));
            $this->fail('A stale active actor must not authorize a write.');
        } catch (AuthorizationException) {
            $this->assertSame(0, StockEvent::count());
        }
        $this->assertSame(0, StockMovement::count());
        $this->assertSame(0, StockBalance::count());
    }

    public function test_overflow_and_negative_intermediate_balance_roll_back_the_entire_event(): void
    {
        $fixture = $this->openingFixture(['SELLABLE' => '999999999999999.999']);
        DB::transaction(fn () => app(PostStockEvent::class)->post($fixture['actor'], 'OPENING', 'OPENING', $fixture['source']->id, 'max-opening', $fixture['lines']));
        $fixture['site']->update(['opening_status' => 'READY_TO_OPERATE']);
        $shift = Shift::factory()->create(['site_id' => $fixture['site']->id]);
        $base = [...$fixture['lines'][0], 'qty_delta' => '0.001', 'shift_id' => $shift->id, 'business_period_id' => $shift->business_period_id];
        $source = $this->registerFixture([$fixture['site']->id], [$base]);
        try {
            DB::transaction(fn () => app(PostStockEvent::class)->post($fixture['actor'], 'ADJUSTMENT', 'FIXTURE', $source, 'overflow-balance', [$base]));
            $this->fail('An exact decimal sum cannot exceed DECIMAL(18,3).');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('lines.0.qty_delta', $exception->errors());
        }
        $negative = [...$base, 'condition' => 'HOLD', 'qty_delta' => '-1.000'];
        $positive = [...$negative, 'qty_delta' => '1.000'];
        $source = $this->registerFixture([$fixture['site']->id], [$negative, $positive]);
        try {
            DB::transaction(fn () => app(PostStockEvent::class)->post($fixture['actor'], 'ADJUSTMENT', 'FIXTURE', $source, 'temporary-negative', [$negative, $positive]));
            $this->fail('A later credit must not hide a negative intermediate balance.');
        } catch (DomainError $exception) {
            $this->assertSame('STOCK_INSUFFICIENT', $exception->errorCode);
        }
        $this->assertSame(1, StockEvent::count());
        $this->assertSame(1, StockMovement::count());
        $this->assertSame('999999999999999.999', StockBalance::sole()->qty);
    }
}
