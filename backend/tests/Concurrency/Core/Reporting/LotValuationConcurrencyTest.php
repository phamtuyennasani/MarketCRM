<?php

namespace Tests\Concurrency\Core\Reporting;

use App\Models\Lot;
use App\Models\LotCostVersion;
use App\Models\LotValuationRequest;
use App\Models\LotValuationRow;
use App\Models\LotValuationRun;
use App\Models\RequestResult;
use App\Models\StockEvent;
use Tests\Feature\Core\Reporting\ValuationTestCase;

class LotValuationConcurrencyTest extends ValuationTestCase
{
    public function test_two_price_commands_lock_the_same_lot_and_only_one_expected_version_wins(): void
    {
        $this->stock(['3']);
        $outcomes = $this->race('price');
        $this->assertSame(1, $outcomes['a']['result']['cost_version']);
        $this->assertSame('LOT_COST_VERSION_CONFLICT', $outcomes['b']['error_code']);
        $this->assertSame(1, LotCostVersion::count());
        $this->assertSame(1, LotValuationRequest::count());
        $this->assertSame(1, RequestResult::where('operation', 'inventory.lot-cost.post')->count());
        $this->contention($outcomes, 'lots');
    }

    public function test_two_workers_rebuilding_one_request_have_one_live_lease_and_one_complete_run(): void
    {
        $this->stock(['3']);
        $price = $this->postCost();
        $events = StockEvent::count();
        $outcomes = $this->race('same_request', $price['valuation_request_id']);
        $this->assertTrue($outcomes['a']['processed']);
        $this->assertFalse($outcomes['b']['processed']);
        $this->assertSame(1, LotValuationRun::count());
        $this->assertSame(1, LotValuationRow::count());
        $this->assertSame(1, LotValuationRequest::query()->sole()->attempts);
        $this->assertSame('COMPLETED', LotValuationRequest::query()->sole()->status);
        $this->assertSame($events, StockEvent::count());
        $this->contention($outcomes, 'lot_valuation_requests');
    }

    public function test_ac10_old_job_finishes_after_new_price_job_without_overwriting_current_publication(): void
    {
        $this->stock(['3']);
        $price = $this->postCost();
        $outcomes = $this->race('old_version', $price['valuation_request_id']);
        $this->assertTrue($outcomes['a']['processed']);
        $this->assertTrue($outcomes['b']['processed']);
        $this->assertSame(2, LotValuationRun::count());
        $this->assertSame(2, LotValuationRow::count());
        $this->assertSame(2, LotValuationRequest::where('status', 'COMPLETED')->count());
        $lot = Lot::query()->findOrFail($this->lots[0]->id);
        $run = $lot->currentValuationRun;
        $this->assertSame($lot->current_cost_version_id, $run->cost_version_id);
        $this->assertSame('12000.0000', $run->unit_cost_snapshot);
        $this->assertSame('36000.0000000', $run->totals['inventory_value_exact7']);
        $this->assertSame(1, $outcomes['a']['initial']['snapshot_open']);
    }

    public function test_expired_lease_is_reclaimed_and_the_old_worker_cannot_publish_after_its_replacement(): void
    {
        $this->stock(['3']);
        $price = $this->postCost();
        $outcomes = $this->race('expired_lease', $price['valuation_request_id']);
        $this->assertFalse($outcomes['a']['processed']);
        $this->assertTrue($outcomes['b']['processed']);
        $this->assertSame(2, LotValuationRequest::query()->sole()->attempts);
        $this->assertSame(1, LotValuationRun::count());
        $this->assertSame(1, LotValuationRow::count());
        $this->assertSame('COMPLETED', LotValuationRequest::query()->sole()->status);
        $this->assertNull(LotValuationRequest::query()->sole()->lease_token);
        $this->assertSame(1, $outcomes['a']['initial']['snapshot_open']);
    }

    /** @return array<string,mixed> */
    private function race(string $scenario, ?string $requestId = null): array
    {
        $outcomes = (new LotValuationProcessHarness)->run($scenario, ['actor_id' => $this->actor->id, 'site_id' => $this->site->id,
            'lot_id' => $this->lots[0]->id, 'version' => $this->lots[0]->fresh()->version, 'request_id' => $requestId]);
        $this->assertNotSame($outcomes['a']['pid'], $outcomes['b']['pid']);
        $this->assertNotSame($outcomes['a']['connection_id'], $outcomes['b']['connection_id']);
        foreach ($outcomes as $outcome) {
            $this->assertSame(config('crm.schema_profile'), $outcome['schema_profile']);
            $this->assertSame('READ-COMMITTED', $outcome['isolation']);
            $this->assertSame(0, $outcome['transaction_level']);
        }

        return $outcomes;
    }

    /** @param array<string,mixed> $outcomes */
    private function contention(array $outcomes, string $table): void
    {
        $this->assertSame(1, $outcomes['a']['initial']['transaction_level']);
        $this->assertSame($outcomes['b']['connection_id'], $outcomes['a']['contention']['connection_id']);
        $this->assertStringContainsString(chr(96).$table.chr(96), $outcomes['a']['contention']['sql']);
        $this->assertStringContainsString('for update', $outcomes['a']['contention']['sql']);
    }
}
