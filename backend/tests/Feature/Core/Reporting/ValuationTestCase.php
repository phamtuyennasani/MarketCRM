<?php

namespace Tests\Feature\Core\Reporting;

use App\Models\LotCostVersion;
use App\Models\LotValuationRequest;
use App\Models\LotValuationRun;
use App\Models\StockMovement;
use App\Modules\Inventory\Actions\PostLotCostVersion;
use App\Support\Clock\Clock;
use App\Support\Decimal\Quantity;
use App\Support\Decimal\UnitPrice;
use Illuminate\Support\Facades\Queue;
use Tests\Feature\Core\StockCounts\StockCountTestCase;
use Tests\Support\UsesCommittedTransferDatabase;

abstract class ValuationTestCase extends StockCountTestCase
{
    use UsesCommittedTransferDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Queue::fake();
    }

    /** @return array<string,mixed> */
    protected function postCost(string $value = '10000', string $key = 'valuation-cost-1', int $lotIndex = 0): array
    {
        $lot = $this->lots[$lotIndex]->fresh();

        return app(PostLotCostVersion::class)->handle($this->actor, $lot->id, $key, ['site_id' => $this->site->id, 'version' => $lot->version, 'unit_cost' => $value, 'reason' => 'Xác nhận giá vốn']);
    }

    /** @return array<string,mixed> */
    protected function runValues(LotValuationRequest $request): array
    {
        $cost = LotCostVersion::query()->findOrFail($request->cost_version_id);

        return ['request_id' => $request->id, 'lot_id' => $request->lot_id, 'cost_version_id' => $cost->id, 'cost_version_number' => $cost->version,
            'unit_cost_snapshot' => $cost->unit_cost, 'cost_recorded_at' => $cost->recorded_at, 'data_as_of' => app(Clock::class)->now(),
            'source_fingerprint' => str_repeat('a', 64), 'totals' => ['schema' => 1], 'completed_at' => app(Clock::class)->now()];
    }

    /** @return array<string,mixed> */
    protected function rowValues(LotValuationRun $run): array
    {
        $movement = StockMovement::query()->where('lot_id', $run->lot_id)->firstOrFail();
        $row = $movement->only(['event_id', 'lot_id', 'site_id', 'location_id', 'location_type', 'condition', 'shift_id', 'business_period_id', 'qty_delta', 'event_type']);

        return [...$row, 'movement_id' => $movement->id, 'run_id' => $run->id, 'unit_cost_snapshot' => $run->unit_cost_snapshot,
            'exact_amount7' => (string) UnitPrice::of($run->unit_cost_snapshot)->amountFor(Quantity::of($movement->qty_delta)),
            'source_document_type' => $movement->event->source_document_type, 'source_document_id' => $movement->event->source_document_id,
            'posted_at' => $movement->event->posted_at, 'classification' => 'OPENING'];
    }
}
