<?php

namespace Tests\Feature\Core\Reporting;

use App\Models\LotCostVersion;
use App\Models\LotValuationRequest;
use App\Models\Permission;
use App\Models\RequestResult;
use App\Models\ShiftCloseSnapshot;
use App\Models\Site;
use App\Models\StockEvent;
use App\Models\StockMovement;
use App\Modules\Inventory\Actions\PostLotCostVersion;
use App\Modules\Inventory\Queries\ReadSnapshot;
use App\Modules\Inventory\Services\LotCostSelector;
use App\Support\Clock\Clock;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Validation\ValidationException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Unit\Shared\FrozenClock;

class LotCostCommandsTest extends ValuationTestCase
{
    public function test_ac06_ac08_ac62_exhausted_pending_lot_can_sell_close_then_receive_price_without_rewriting_frozen_history(): void
    {
        $this->stock(['2']);
        $this->postSale($this->confirmed($this->input('2')));
        $closed = $this->closeCount($this->approveCount($this->saveCount($this->beginCount())));
        $snapshot = ShiftCloseSnapshot::query()->findOrFail($closed['document_id']);
        $before = $snapshot->getRawOriginal();
        $frozenCosts = $snapshot->costLots()->sole()->getRawOriginal();
        $stock = StockMovement::query()->get()->map->getRawOriginal()->all();
        $this->assertSame('PENDING', $snapshot->costLots()->sole()->cost_status);
        app()->instance(Clock::class, new FrozenClock(new \DateTimeImmutable('2026-12-04T10:00:00Z')));
        $v1 = $this->postCost('10000', 'after-close-v1');
        app()->instance(Clock::class, new FrozenClock(new \DateTimeImmutable('2026-12-05T10:00:00Z')));
        $v2 = $this->postCost('12000', 'after-close-v2');
        $selected = app(ReadSnapshot::class)->run(fn () => [
            app(LotCostSelector::class)->select([$this->lots[0]->id], '2026-12-03T10:00:00Z'),
            app(LotCostSelector::class)->select([$this->lots[0]->id], '2026-12-04T10:00:00Z'),
            app(LotCostSelector::class)->select([$this->lots[0]->id], '2026-12-05T10:00:00Z')]);
        $this->assertNull($selected[0][$this->lots[0]->id]['unit_cost']);
        $this->assertSame($v1['cost_version_id'], $selected[1][$this->lots[0]->id]['cost_version_id']);
        $this->assertSame($v2['cost_version_id'], $selected[2][$this->lots[0]->id]['cost_version_id']);
        $this->assertSame($before, $snapshot->fresh()->getRawOriginal());
        $this->assertSame($frozenCosts, $snapshot->costLots()->sole()->getRawOriginal());
        $this->assertSame($stock, StockMovement::query()->get()->map->getRawOriginal()->all());
        $this->assertSame(2, LotValuationRequest::count());
    }

    public function test_zero_is_known_and_same_timestamp_uses_the_higher_cost_version(): void
    {
        $this->stock(['3']);
        $zero = $this->postCost('0');
        $second = $this->postCost('0.0001', 'second-price');
        $this->assertSame('0.0000', $zero['unit_cost']);
        $this->assertSame('KNOWN', $this->lots[0]->fresh()->cost_status);
        $costs = app(ReadSnapshot::class)->run(fn () => app(LotCostSelector::class)->select([$this->lots[0]->id], $zero['recorded_at']));
        $this->assertSame($second['cost_version_id'], $costs[$this->lots[0]->id]['cost_version_id']);
        $this->assertSame('0.0001', $costs[$this->lots[0]->id]['unit_cost']);
    }

    /** @return array<string,array{mixed}> */
    public static function invalidCosts(): array
    {
        return ['null' => [null], 'float' => [1.25], 'integer' => [0], 'negative' => ['-0.0001'], 'five fractions' => ['1.00001'], 'overflow' => ['100000000000000'], 'exponent' => ['1e3']];
    }

    #[DataProvider('invalidCosts')]
    public function test_invalid_costs_do_not_create_a_version_request_or_command_result(mixed $cost): void
    {
        $this->stock(['3']);
        $events = StockEvent::count();
        try {
            app(PostLotCostVersion::class)->handle($this->actor, $this->lots[0]->id, 'invalid-cost', ['site_id' => $this->site->id, 'version' => 1, 'unit_cost' => $cost, 'reason' => 'Xác nhận']);
            $this->fail('Expected validation.');
        } catch (ValidationException $error) {
            $this->assertArrayHasKey('unit_cost', $error->errors());
        }
        $this->assertSame(0, LotCostVersion::count());
        $this->assertSame(0, LotValuationRequest::count());
        $this->assertSame(0, RequestResult::where('request_key', 'invalid-cost')->count());
        $this->assertSame($events, StockEvent::count());
    }

    public function test_replay_survives_version_change_but_enforces_current_read_permission_and_rejects_changed_payload(): void
    {
        $this->stock(['3']);
        $lot = $this->lots[0];
        $input = ['site_id' => $this->site->id, 'version' => 1, 'unit_cost' => '10000', 'reason' => 'Xác nhận'];
        $action = app(PostLotCostVersion::class);
        $first = $action->handle($this->actor, $lot->id, 'price-replay', $input);
        $this->postCost('12000', 'later-price');
        $role = $this->actor->roles()->sole();
        $role->permissions()->detach(Permission::where('code', 'costs.manage')->sole());
        $this->assertEquals($first, $action->handle($this->actor, $lot->id, 'price-replay', $input));
        $this->domain('REQUEST_KEY_CONFLICT', fn () => $action->handle($this->actor, $lot->id, 'price-replay', [...$input, 'unit_cost' => '10001']));
        $role->permissions()->detach(Permission::where('code', 'costs.view')->sole());
        try {
            $action->handle($this->actor, $lot->id, 'price-replay', $input);
            $this->fail('Expected current ACL rejection.');
        } catch (AuthorizationException) {
            $this->assertSame(2, LotCostVersion::count());
        }
    }

    public function test_scope_cannot_use_an_assigned_but_unrelated_site_or_invented_payload_fields(): void
    {
        $this->stock(['3']);
        $other = Site::factory()->create();
        $this->actor->sites()->attach($other);
        $input = ['site_id' => $other->id, 'version' => 1, 'unit_cost' => '10000', 'reason' => 'Xác nhận'];
        try {
            app(PostLotCostVersion::class)->handle($this->actor, $this->lots[0]->id, 'foreign-lot-cost', $input);
            $this->fail('Expected related-lot scope.');
        } catch (AuthorizationException) {
            $this->assertSame(0, LotCostVersion::count());
        }
        try {
            app(PostLotCostVersion::class)->handle($this->actor, $this->lots[0]->id, 'qty-in-cost', [...$input, 'site_id' => $this->site->id, 'qty' => '50']);
            $this->fail('Expected unknown-field rejection.');
        } catch (ValidationException $error) {
            $this->assertArrayHasKey('qty', $error->errors());
        }
        $this->assertSame(0, LotValuationRequest::count());
    }
}
