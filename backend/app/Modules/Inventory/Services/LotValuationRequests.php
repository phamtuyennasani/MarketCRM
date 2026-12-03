<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Services;

use App\Models\Lot;
use App\Models\LotCostVersion;
use App\Models\LotValuationRequest;
use App\Modules\Inventory\Jobs\RebuildLotValuation;
use App\Support\Clock\Clock;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use LogicException;
use Throwable;

final class LotValuationRequests
{
    public function __construct(private Clock $clock) {}

    /** Caller holds the Lot lock/new-Lot ownership in its business transaction. */
    public function recordWithinTransaction(Lot $lot, LotCostVersion $cost, bool $dispatch = true): LotValuationRequest
    {
        if (DB::transactionLevel() < 1 || $cost->lot_id !== $lot->id) {
            throw new LogicException('Valuation request must share the lot-cost transaction and lot.');
        }
        $request = LotValuationRequest::query()->firstOrCreate(['lot_id' => $lot->id, 'cost_version_id' => $cost->id],
            ['status' => 'PENDING', 'attempts' => 0, 'requested_at' => $this->clock->now()]);
        if ($dispatch) {
            DB::afterCommit(fn () => $this->enqueue($request->id));
        }

        return $request;
    }

    /** Transport failure never changes the committed cost or removes its durable request. */
    public function enqueue(string $requestId): bool
    {
        try {
            RebuildLotValuation::dispatch($requestId);

            return true;
        } catch (Throwable $error) {
            Log::warning('lot-valuation.enqueue-failed', ['request_id' => $requestId, 'error_type' => $error::class]);

            return false;
        }
    }

    /** @return array{backfilled:int,enqueued:int} */
    public function recover(int $limit = 100, bool $retryFailed = false): array
    {
        $backfilled = 0;
        if ($retryFailed) {
            $terminal = LotValuationRequest::query()->where('status', 'FAILED')->whereNull('next_attempt_at')->orderBy('requested_at')->orderBy('id')->limit($limit)->get(['id', 'lot_id']);
            foreach ($terminal as $candidate) {
                DB::transaction(function () use ($candidate): void {
                    $lot = Lot::query()->whereKey($candidate->lot_id)->lockForUpdate()->firstOrFail();
                    $request = LotValuationRequest::query()->whereKey($candidate->id)->lockForUpdate()->firstOrFail();
                    if ($request->status !== 'FAILED' || $request->next_attempt_at !== null || $request->cost_version_id !== $lot->current_cost_version_id || $request->attempts >= 4294967295) {
                        return;
                    }
                    $request->fill(['status' => 'PENDING', 'next_attempt_at' => $this->clock->now(), 'lease_token' => null, 'lease_until' => null, 'completed_at' => null])->save();
                }, 3);
            }
        }
        $missing = Lot::query()->where('cost_status', 'KNOWN')->whereNotNull('current_cost_version_id')
            ->whereNotExists(fn ($query) => $query->selectRaw('1')->from('lot_valuation_requests')->whereColumn('lot_valuation_requests.lot_id', 'lots.id')->whereColumn('lot_valuation_requests.cost_version_id', 'lots.current_cost_version_id'))
            ->orderBy('id')->limit($limit)->pluck('id');
        foreach ($missing as $id) {
            $created = DB::transaction(function () use ($id): bool {
                $lot = Lot::query()->whereKey($id)->lockForUpdate()->firstOrFail();
                if ($lot->current_cost_version_id === null) {
                    return false;
                }
                $cost = LotCostVersion::query()->whereKey($lot->current_cost_version_id)->where('lot_id', $lot->id)->firstOrFail();

                return $this->recordWithinTransaction($lot, $cost, dispatch: false)->wasRecentlyCreated;
            }, 3);
            if ($created) {
                $backfilled++;
            }
        }
        $now = $this->clock->now();
        $requests = LotValuationRequest::query()->where(function ($query) use ($now): void {
            $query->where(fn ($pending) => $pending->where('status', 'PENDING')->where(fn ($due) => $due->whereNull('next_attempt_at')->orWhere('next_attempt_at', '<=', $now)))
                ->orWhere(fn ($failed) => $failed->where('status', 'FAILED')->whereNotNull('next_attempt_at')->where('next_attempt_at', '<=', $now))
                ->orWhere(fn ($running) => $running->where('status', 'RUNNING')->where('lease_until', '<=', $now));
        })->orderBy('requested_at')->orderBy('id')->limit($limit)->pluck('id');
        $enqueued = 0;
        foreach ($requests as $id) {
            if ($this->enqueue($id)) {
                $enqueued++;
            }
        }

        return ['backfilled' => $backfilled, 'enqueued' => $enqueued];
    }
}
