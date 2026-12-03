<?php

declare(strict_types=1);

namespace App\Modules\Payments\CashClose\Services;

use App\Models\CashCount;
use App\Models\CashSession;
use App\Models\Shift;
use App\Models\ShiftCloseSnapshot;
use App\Models\Site;
use App\Models\StockCount;
use App\Models\User;
use App\Modules\Identity\Access;
use App\Modules\Payments\CashClose\Support\CashCloseGuard as Guard;
use App\Modules\Payments\Contracts\ShiftCashLifecycle;
use App\Modules\Payments\PaymentRuntime;
use App\Modules\Payments\StockOnlyCashLifecycle;
use App\Support\Commands\CommandContext;
use App\Support\Errors\DomainError;
use Illuminate\Support\Str;

final class ShiftCashLifecycleService implements ShiftCashLifecycle
{
    public function __construct(private StockOnlyCashLifecycle $stockOnly, private PaymentRuntime $runtime, private Access $access,
        private CashCloseCutoff $cutoffs, private CashCloseClaims $claims, private CashCountState $states) {}

    public function lockShift(Site $site, string $shiftId, string $status): Shift
    {
        // Discover mode without locking Shift; settings must precede Shift/Cash locks.
        $scope = Shift::query()->whereKey($shiftId)->where('site_id', $site->id)->first();
        if ($scope?->operating_mode !== 'STOCK_AND_CASH') {
            return $this->stockOnly->lockShift($site, $shiftId, $status);
        }
        $this->runtime->active($site->id);
        $shift = Shift::query()->whereKey($shiftId)->where('site_id', $site->id)->lockForUpdate()->firstOrFail();
        Guard::check($shift->status === $status && $shift->operating_mode === 'STOCK_AND_CASH', 'SHIFT_CHANGED');
        $this->cash($shift);

        return $shift;
    }

    public function prepareBegin(User $actor, Shift $shift): ?array
    {
        if ($shift->operating_mode === 'STOCK_ONLY') {
            return null;
        }
        $this->access->authorize($actor, 'cash.view', $shift->site_id);
        $this->access->authorize($actor, 'cash.count', $shift->site_id);

        return $this->cutoffs->capture($shift, $this->cash($shift));
    }

    public function begin(User $actor, Shift $shift, StockCount $stockCount, ?array $prepared, CommandContext $context, array $payload, array $result): array
    {
        if ($prepared === null) {
            return $result;
        }
        $cash = CashSession::query()->where('shift_id', $shift->id)->where('site_id', $shift->site_id)->lockForUpdate()->firstOrFail();
        Guard::check($cash->state === 'OPEN' && $shift->status === 'COUNTING', 'CASH_COUNT_STATE');
        $id = (string) Str::uuid();
        $request = $this->claims->id($context);
        $result = [...$result, 'cash_count_id' => $id, 'cash_count_version' => 1, 'cash_cutoff_fingerprint' => $prepared['cutoff_fingerprint']];
        $manifest = $this->claims->manifest($context, $payload, $result);
        $count = CashCount::query()->create(['id' => $id, 'code' => 'KQ-'.strtoupper(substr($id, -12)),
            'site_id' => $shift->site_id, 'cash_session_id' => $cash->id, 'shift_id' => $shift->id, 'business_period_id' => $shift->business_period_id,
            'stock_count_id' => $stockCount->id, 'status' => 'DRAFT', 'version' => 1, 'created_by' => $actor->id,
            'started_at' => $stockCount->started_at, 'cutoff_at' => $stockCount->cutoff_at,
            'cutoff_sequence' => $cash->last_sequence, 'cutoff_cash_version' => $cash->version, 'expected_amount' => $cash->posted_balance,
            ...$prepared, 'begin_request_result_id' => $request, 'current_request_result_id' => $request,
            'current_manifest' => ['history' => [['request_result_id' => $request, 'claim' => $manifest]]]]);
        $cash->fill(['state' => 'COUNTING'])->save();
        $this->states->assertPosting($count, $context);

        return $result;
    }

    public function assertChange(User $actor, Shift $shift, StockCount $stockCount, string $verb): void
    {
        if ($shift->operating_mode === 'STOCK_ONLY') {
            return;
        }
        $count = CashCount::query()->where('stock_count_id', $stockCount->id)->where('cash_session_id', $this->cash($shift)->id)->lockForUpdate()->firstOrFail();
        $this->states->read($count, 'mysql', true);
        if ($verb === 'cancel') {
            $this->access->authorize($actor, 'cash.view', $shift->site_id);
            $this->access->authorize($actor, 'cash.count', $shift->site_id);
        }
        if ($verb === 'cancel' && $count->status !== 'DRAFT') {
            throw new DomainError('CASH_COUNT_CANCEL_REQUIRES_DRAFT', 'Cần trả kiểm đếm quỹ về nháp trước khi hủy đồng thời kiểm kê kho.');
        }
    }

    public function cancelled(User $actor, Shift $shift, StockCount $stockCount, CommandContext $context, array $payload, array $result): void
    {
        if ($shift->operating_mode === 'STOCK_ONLY') {
            return;
        }
        $count = CashCount::query()->where('stock_count_id', $stockCount->id)->lockForUpdate()->firstOrFail();
        $request = $this->claims->id($context);
        $history = $count->current_manifest['history'];
        $history[] = ['request_result_id' => $request, 'claim' => $this->claims->manifest($context, $payload, $result)];
        $count->fill(['status' => 'CANCELLED', 'version' => $count->version + 1, 'cancelled_by' => $actor->id,
            'cancelled_at' => $stockCount->cancelled_at, 'cancel_reason' => $stockCount->cancel_reason,
            'current_request_result_id' => $request, 'current_manifest' => ['history' => $history]])->save();
        CashSession::query()->whereKey($count->cash_session_id)->firstOrFail()->fill(['state' => 'OPEN'])->save();
        $this->states->assertPosting($count, $context);
    }

    public function prepareClose(User $actor, Shift $shift, StockCount $stockCount, array $input, CommandContext $context): ?array
    {
        if ($shift->operating_mode === 'STOCK_ONLY') {
            Guard::check(! isset($input['cash_count_id']) && ! isset($input['cash_count_version']), 'STOCK_ONLY_CASH_INPUT');

            return null;
        }
        $this->access->authorize($actor, 'cash.view', $shift->site_id);
        $this->access->authorize($actor, 'cash.count.approve', $shift->site_id);
        $count = CashCount::query()->whereKey($input['cash_count_id'] ?? '')->where('stock_count_id', $stockCount->id)->lockForUpdate()->first();
        if (! $count || $count->version !== ($input['cash_count_version'] ?? null)) {
            throw new DomainError('CASH_COUNT_VERSION_CONFLICT', 'Cần chọn đúng kiểm đếm quỹ và phiên bản hiện tại.');
        }
        $state = $this->states->read($count, 'mysql', true);
        Guard::check($count->status === 'APPROVED' && $count->approved_version === $count->version, 'CASH_COUNT_NOT_APPROVED');
        $fresh = $this->cutoffs->capture($shift, $this->cash($shift));
        Guard::check($fresh['cutoff_fingerprint'] === $count->cutoff_fingerprint, 'CASH_COUNT_CUTOFF_CHANGED');

        $count->fill(['status' => 'POSTING', 'close_request_result_id' => $this->claims->id($context)])->save();

        return $state['count'];
    }

    public function closed(User $actor, Shift $shift, StockCount $stockCount, ShiftCloseSnapshot $snapshot, ?array $prepared,
        CommandContext $context, array $payload, array $result): array
    {
        if ($prepared === null) {
            return $result;
        }
        $count = CashCount::query()->whereKey($prepared['id'])->lockForUpdate()->firstOrFail();
        $request = $this->claims->id($context);
        $result = [...$result, 'cash_count_id' => $count->id, 'cash_count_version' => $count->version + 1];
        $history = $count->current_manifest['history'];
        $history[] = ['request_result_id' => $request, 'claim' => $this->claims->manifest($context, $payload, $result)];
        $count->fill(['status' => 'POSTED', 'version' => $count->version + 1, 'posted_by' => $actor->id, 'posted_at' => $snapshot->closed_at,
            'shift_close_snapshot_id' => $snapshot->id, 'close_request_result_id' => $request, 'current_request_result_id' => $request,
            'current_manifest' => ['history' => $history]])->save();
        CashSession::query()->whereKey($count->cash_session_id)->firstOrFail()->fill(['state' => 'CLOSED', 'closed_by' => $actor->id, 'closed_at' => $snapshot->closed_at])->save();
        $this->states->assertPosting($count, $context);

        return $result;
    }

    private function cash(Shift $shift): CashSession
    {
        $cash = CashSession::query()->where('site_id', $shift->site_id)->where('shift_id', $shift->id)
            ->where('business_period_id', $shift->business_period_id)->lockForUpdate()->firstOrFail();
        Guard::check($cash->state === $shift->status && $cash->expected_operating_mode === 'STOCK_AND_CASH', 'CASH_COUNT_STATE');

        return $cash;
    }
}
