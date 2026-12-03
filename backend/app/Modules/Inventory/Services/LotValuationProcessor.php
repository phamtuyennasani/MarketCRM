<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Services;

use App\Models\Lot;
use App\Models\LotCostVersion;
use App\Models\LotValuationRequest;
use App\Models\LotValuationRow;
use App\Models\LotValuationRun;
use App\Models\StockMovement;
use App\Modules\Inventory\Queries\ReadSnapshot;
use App\Modules\Reporting\Services\LotValuationSnapshot;
use App\Support\Clock\Clock;
use App\Support\Commands\CanonicalPayload;
use App\Support\Decimal\Quantity;
use App\Support\Decimal\UnitPrice;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use LogicException;
use Throwable;

final class LotValuationProcessor
{
    public function __construct(private ReadSnapshot $snapshot, private LotValuationSnapshot $calculator, private Clock $clock, private CanonicalPayload $payloads) {}

    public function handle(string $requestId): bool
    {
        $claim = $this->claim($requestId);
        if ($claim === null) {
            return false;
        }
        try {
            $dataAsOf = $this->clock->now()->format('Y-m-d\TH:i:s.u\Z');
            $computed = $this->snapshot->run(function () use ($claim, $dataAsOf): array {
                $cost = LotCostVersion::on('mysql_report')->whereKey($claim->cost_version_id)->where('lot_id', $claim->lot_id)->firstOrFail();
                $result = $this->calculator->capture($claim->lot_id, $cost->id, $dataAsOf);
                $this->payloads->normalize($result);

                return ['cost' => $cost, 'snapshot' => $result, 'data_as_of' => $dataAsOf];
            });

            return $this->publish($claim, $computed);
        } catch (Throwable $error) {
            $this->failed($claim, $error);
            throw $error;
        }
    }

    /** Lease acquisition never holds a request lock while waiting for Lot. */
    private function claim(string $id): ?LotValuationRequest
    {
        return DB::transaction(function () use ($id): ?LotValuationRequest {
            $request = LotValuationRequest::query()->whereKey($id)->lockForUpdate()->firstOrFail();
            $now = $this->clock->now();
            if ($request->status === 'COMPLETED' || ($request->status === 'RUNNING' && $request->lease_until > $now)
                || ($request->status === 'FAILED' && $request->next_attempt_at === null)
                || ($request->next_attempt_at !== null && $request->next_attempt_at > $now)) {
                return null;
            }
            if ($request->attempts >= 4294967295) {
                throw new LogicException('Valuation attempt count exhausted.');
            }
            $request->fill(['status' => 'RUNNING', 'attempts' => $request->attempts + 1, 'lease_token' => (string) Str::uuid(),
                'lease_until' => $now->modify('+120 seconds'), 'next_attempt_at' => null, 'completed_at' => null])->save();

            return $request;
        }, 3);
    }

    /**
     * @param  array{cost:LotCostVersion,snapshot:array<string,mixed>,data_as_of:string}  $computed
     */
    private function publish(LotValuationRequest $claim, array $computed): bool
    {
        return DB::transaction(function () use ($claim, $computed): bool {
            $lot = Lot::query()->whereKey($claim->lot_id)->lockForUpdate()->firstOrFail();
            $request = LotValuationRequest::query()->whereKey($claim->id)->lockForUpdate()->firstOrFail();
            $now = $this->clock->now();
            if ($request->status !== 'RUNNING' || $request->lease_token !== $claim->lease_token || $request->lease_until <= $now) {
                return false;
            }
            $cost = LotCostVersion::query()->whereKey($request->cost_version_id)->where('lot_id', $lot->id)->firstOrFail();
            if ($cost->id !== $computed['cost']->id || $cost->unit_cost !== $computed['cost']->unit_cost || $cost->version !== $computed['cost']->version
                || $cost->recorded_at != $computed['cost']->recorded_at) {
                throw new LogicException('Immutable valuation cost version changed.');
            }
            $snapshot = $computed['snapshot'];
            if (! is_array($snapshot['rows'] ?? null) || ! array_is_list($snapshot['rows']) || ! is_array($snapshot['totals'] ?? null) || array_is_list($snapshot['totals'])
                || ! is_string($snapshot['source_fingerprint'] ?? null) || preg_match('/\\A[a-f0-9]{64}\\z/D', $snapshot['source_fingerprint']) !== 1) {
                throw new LogicException('Invalid valuation snapshot.');
            }
            $run = LotValuationRun::query()->create(['request_id' => $request->id, 'lot_id' => $lot->id, 'cost_version_id' => $cost->id,
                'cost_version_number' => $cost->version, 'unit_cost_snapshot' => $cost->unit_cost, 'cost_recorded_at' => $cost->recorded_at,
                'data_as_of' => CarbonImmutable::parse($computed['data_as_of'])->utc(), 'source_fingerprint' => $snapshot['source_fingerprint'],
                'totals' => $snapshot['totals'], 'completed_at' => $now]);
            $seen = [];
            foreach ($snapshot['rows'] as $row) {
                $this->row($row, $cost, $computed['data_as_of']);
                if (isset($seen[$row['movement_id']])) {
                    throw new LogicException('Duplicate valuation source movement.');
                }
                $seen[$row['movement_id']] = true;
                LotValuationRow::query()->create([...$row, 'run_id' => $run->id, 'unit_cost_snapshot' => $cost->unit_cost, 'posted_at' => CarbonImmutable::parse($row['posted_at'])->utc()]);
            }
            // Old jobs may retain history, but only the still-current version can publish.
            if ($lot->current_cost_version_id === $cost->id) {
                $lot->fill(['current_valuation_run_id' => $run->id])->save();
            }
            $request->fill(['status' => 'COMPLETED', 'lease_token' => null, 'lease_until' => null, 'completed_at' => $now,
                'next_attempt_at' => null, 'last_error_code' => null])->save();

            return true;
        }, 3);
    }

    /** @param array<string,mixed> $row */
    private function row(array $row, LotCostVersion $cost, string $dataAsOf): void
    {
        $keys = ['movement_id', 'event_id', 'lot_id', 'site_id', 'location_id', 'location_type', 'condition', 'shift_id', 'business_period_id',
            'qty_delta', 'exact_amount7', 'event_type', 'source_document_type', 'source_document_id', 'posted_at', 'classification'];
        $actualKeys = array_keys($row);
        sort($actualKeys);
        sort($keys);
        if ($keys !== $actualKeys || $row['lot_id'] !== $cost->lot_id || ! is_string($row['classification']) || preg_match('/\\A[A-Z][A-Z0-9_]{0,63}\\z/D', $row['classification']) !== 1) {
            throw new LogicException('Valuation row shape/scope mismatch.');
        }
        $movement = StockMovement::query()->whereKey($row['movement_id'])->where('lot_id', $cost->lot_id)->firstOrFail();
        $expected = $movement->only(['id', 'event_id', 'lot_id', 'site_id', 'location_id', 'location_type', 'condition', 'shift_id', 'business_period_id', 'qty_delta', 'event_type']);
        $expected['movement_id'] = $expected['id'];
        unset($expected['id']);
        $event = $movement->event;
        $expected += ['source_document_type' => $event->source_document_type, 'source_document_id' => $event->source_document_id,
            'posted_at' => $event->posted_at->utc()->format('Y-m-d\TH:i:s.u\Z')];
        foreach ($expected as $key => $value) {
            if ($row[$key] !== $value) {
                throw new LogicException('Valuation source movement changed.');
            }
        }
        if (CarbonImmutable::parse($row['posted_at'])->greaterThan(CarbonImmutable::parse($dataAsOf))
            || (string) UnitPrice::of($cost->unit_cost)->amountFor(Quantity::of($row['qty_delta'])) !== $row['exact_amount7']) {
            throw new LogicException('Valuation row amount or data cutoff mismatch.');
        }
    }

    private function failed(LotValuationRequest $claim, Throwable $error): void
    {
        DB::transaction(function () use ($claim, $error): void {
            $request = LotValuationRequest::query()->whereKey($claim->id)->lockForUpdate()->firstOrFail();
            if ($request->status !== 'RUNNING' || $request->lease_token !== $claim->lease_token) {
                return;
            }
            $request->fill(['status' => 'FAILED', 'lease_token' => null, 'lease_until' => null, 'completed_at' => null,
                'last_error_code' => substr(class_basename($error), 0, 100),
                'next_attempt_at' => $request->attempts < 5 ? $this->clock->now()->modify('+'.(30 * $request->attempts).' seconds') : null])->save();
        }, 3);
        Log::warning('lot-valuation.failed', ['request_id' => $claim->id, 'error_type' => $error::class]);
    }
}
