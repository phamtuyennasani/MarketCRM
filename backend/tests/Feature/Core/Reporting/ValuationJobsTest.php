<?php

namespace Tests\Feature\Core\Reporting;

use App\Models\LotCostVersion;
use App\Models\LotValuationRequest;
use App\Models\LotValuationRow;
use App\Models\LotValuationRun;
use App\Models\StockEvent;
use App\Modules\Inventory\Jobs\RebuildLotValuation;
use App\Modules\Inventory\Queries\ReadSnapshot;
use App\Modules\Inventory\Services\LotValuationProcessor;
use App\Modules\Inventory\Services\LotValuationRequests;
use App\Modules\Reporting\Services\LotValuationSnapshot;
use App\Support\Clock\Clock;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\Unit\Shared\FrozenClock;

class ValuationJobsTest extends ValuationTestCase
{
    public function test_rebuild_is_idempotent_frozen_to_its_data_marker_and_does_not_mutate_inventory_or_lot_business_version(): void
    {
        $this->stock(['3']);
        $price = $this->postCost();
        $events = StockEvent::count();
        $version = $this->lots[0]->fresh()->version;
        $processor = app(LotValuationProcessor::class);
        $this->assertTrue($processor->handle($price['valuation_request_id']));
        $this->assertFalse($processor->handle($price['valuation_request_id']));
        $run = LotValuationRun::query()->sole();
        $this->assertSame('30000.0000000', $run->totals['inventory_value_exact7']);
        $this->assertSame($version, $this->lots[0]->fresh()->version);
        $this->assertSame($events, StockEvent::count());
        $this->postSale($this->confirmed($this->input('1')));
        $current = app(ReadSnapshot::class)->run(fn () => app(LotValuationSnapshot::class)->capture($this->lots[0]->id, $price['cost_version_id'], app(Clock::class)->now()->format('Y-m-d\TH:i:s.u\Z')));
        $this->assertSame('2.000', $current['totals']['system_stock_qty']);
        $this->assertSame('3.000', $run->fresh()->totals['system_stock_qty']);
        $this->assertSame(1, LotValuationRun::count());
        $this->assertSame(1, LotValuationRow::count());
    }

    public function test_queue_dispatch_failure_keeps_committed_cost_and_recovery_requeues_the_durable_request(): void
    {
        $this->stock(['3']);
        $bus = Bus::getFacadeRoot();
        Bus::shouldReceive('dispatch')->andThrow(new RuntimeException('Injected queue transport outage.'));
        try {
            $price = $this->postCost();
        } finally {
            Bus::swap($bus);
        }
        $this->assertSame(1, LotCostVersion::count());
        $this->assertSame('PENDING', LotValuationRequest::query()->sole()->status);
        $result = app(LotValuationRequests::class)->recover();
        $this->assertSame(['backfilled' => 0, 'enqueued' => 1], $result);
        Queue::assertPushed(RebuildLotValuation::class, fn ($job) => $job->requestId === $price['valuation_request_id']);
        $this->assertTrue(app(LotValuationProcessor::class)->handle($price['valuation_request_id']));
    }

    public function test_recovery_backfills_only_the_current_legacy_cost_and_can_recover_an_expired_running_request(): void
    {
        $this->stock(['3']);
        $lot = $this->lots[0];
        LotCostVersion::factory()->create(['lot_id' => $lot->id, 'unit_cost' => '10000', 'version' => 1]);
        $latest = LotCostVersion::factory()->create(['lot_id' => $lot->id, 'unit_cost' => '12000', 'version' => 2]);
        $lot->update(['cost_status' => 'KNOWN', 'current_cost_version_id' => $latest->id]);
        $this->assertSame(['backfilled' => 1, 'enqueued' => 1], app(LotValuationRequests::class)->recover());
        $request = LotValuationRequest::query()->sole();
        $this->assertSame($latest->id, $request->cost_version_id);
        $request->update(['status' => 'RUNNING', 'lease_token' => 'a17a26d2-2eb6-4f02-819a-7d14621fac12', 'lease_until' => app(Clock::class)->now()->modify('-1 second')]);
        $this->assertSame(['backfilled' => 0, 'enqueued' => 1], app(LotValuationRequests::class)->recover());
        $this->assertTrue(app(LotValuationProcessor::class)->handle($request->id));
        $this->assertSame(2, LotCostVersion::count());
    }

    public function test_retry_limit_requires_explicit_operator_flag_and_preserves_attempt_history(): void
    {
        $this->stock(['3']);
        $price = $this->postCost();
        $event = 'eloquent.created: '.LotValuationRow::class;
        Event::listen($event, fn () => throw new RuntimeException('Persistent source failure.'));
        try {
            for ($attempt = 1; $attempt <= 5; $attempt++) {
                try {
                    app(LotValuationProcessor::class)->handle($price['valuation_request_id']);
                    $this->fail('Expected failure.');
                } catch (RuntimeException $error) {
                    $this->assertSame('Persistent source failure.', $error->getMessage());
                }
                $request = LotValuationRequest::query()->sole();
                $this->assertSame($attempt, $request->attempts);
                $this->assertSame('FAILED', $request->status);
                if ($attempt < 5) {
                    $this->assertNotNull($request->next_attempt_at);
                }
                app()->instance(Clock::class, new FrozenClock(app(Clock::class)->now()->modify('+200 seconds')));
            }
        } finally {
            Event::forget($event);
        }
        $this->assertNull(LotValuationRequest::query()->sole()->next_attempt_at);
        $this->assertSame(['backfilled' => 0, 'enqueued' => 0], app(LotValuationRequests::class)->recover());
        $this->assertSame(0, Artisan::call('crm:recover-lot-valuations', ['--retry-failed' => true]));
        $this->assertSame('PENDING', LotValuationRequest::query()->sole()->status);
        $this->assertTrue(app(LotValuationProcessor::class)->handle($price['valuation_request_id']));
        $this->assertSame(6, LotValuationRequest::query()->sole()->attempts);
        $this->assertSame('COMPLETED', LotValuationRequest::query()->sole()->status);
    }

    public function test_operator_retry_does_not_revive_terminal_work_for_a_superseded_price(): void
    {
        $this->stock(['3']);
        $first = $this->postCost();
        $old = LotValuationRequest::query()->findOrFail($first['valuation_request_id']);
        $old->update(['status' => 'FAILED', 'attempts' => 5, 'next_attempt_at' => null, 'last_error_code' => 'OldFailure']);
        $second = $this->postCost('12000', 'latest-cost');
        $this->assertSame(0, Artisan::call('crm:recover-lot-valuations', ['--retry-failed' => true]));
        $this->assertSame('FAILED', $old->fresh()->status);
        $this->assertNull($old->fresh()->next_attempt_at);
        $this->assertTrue(app(LotValuationProcessor::class)->handle($second['valuation_request_id']));
        $this->assertSame($second['cost_version_id'], $this->lots[0]->fresh()->currentValuationRun->cost_version_id);
    }

    /** @return array<string,array{string,string}> */
    public static function faultPoints(): array
    {
        return ['after run insert' => [LotValuationRun::class, 'created'], 'after row insert' => [LotValuationRow::class, 'created'],
            'after completed request update' => [LotValuationRequest::class, 'updated']];
    }

    #[DataProvider('faultPoints')]
    public function test_publish_fault_rolls_back_the_whole_run_and_recovery_retries_once(string $model, string $verb): void
    {
        $this->stock(['3']);
        $price = $this->postCost();
        $events = StockEvent::count();
        $event = 'eloquent.'.$verb.': '.$model;
        Event::listen($event, function ($record): void {
            if ($record instanceof LotValuationRequest && $record->status !== 'COMPLETED') {
                return;
            }
            throw new RuntimeException('Injected atomic valuation failure.');
        });
        try {
            app(LotValuationProcessor::class)->handle($price['valuation_request_id']);
            $this->fail('Expected injected failure.');
        } catch (RuntimeException $error) {
            $this->assertSame('Injected atomic valuation failure.', $error->getMessage());
        } finally {
            Event::forget($event);
        }
        $request = LotValuationRequest::query()->sole();
        $this->assertSame('FAILED', $request->status);
        $this->assertSame(0, LotValuationRun::count());
        $this->assertSame(0, LotValuationRow::count());
        $this->assertNull($this->lots[0]->fresh()->current_valuation_run_id);
        $this->assertSame($events, StockEvent::count());
        $this->assertSame(1, LotCostVersion::count());
        app()->instance(Clock::class, new FrozenClock(app(Clock::class)->now()->modify('+31 seconds')));
        $this->assertTrue(app(LotValuationProcessor::class)->handle($request->id));
        $this->assertFalse(app(LotValuationProcessor::class)->handle($request->id));
        $this->assertSame('COMPLETED', $request->fresh()->status);
        $this->assertSame(2, $request->fresh()->attempts);
        $this->assertSame(1, LotValuationRun::count());
        $this->assertSame(1, LotValuationRow::count());
    }
}
