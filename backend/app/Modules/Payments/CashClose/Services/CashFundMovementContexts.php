<?php

declare(strict_types=1);

namespace App\Modules\Payments\CashClose\Services;

use App\Models\CashFundMovement;
use App\Models\CashSession;
use App\Models\ReceivableCutoverBatch;
use App\Models\Shift;
use App\Models\Site;
use App\Models\SitePaymentSetting;
use App\Models\User;
use App\Modules\Identity\Access;
use App\Modules\Inventory\Queries\ReadSnapshot;
use App\Modules\Payments\CashClose\Data\CancelCashFundMovementData;
use App\Modules\Payments\CashClose\Data\ConfirmCashFundMovementData;
use App\Modules\Payments\CashClose\Data\CreateCashFundMovementData;
use App\Modules\Payments\PaymentRuntime;
use App\Modules\Payments\Refunds\Data\RefundLockIds;
use App\Modules\Payments\Refunds\Services\CashReservationState;
use App\Modules\Payments\Refunds\Services\RefundContexts;
use App\Modules\Payments\Refunds\Support\RefundGuard as Guard;
use App\Support\Errors\DomainError;

/** Site -> financial setting -> Shift/Cash -> sorted discovered accounts -> current source proof. */
final class CashFundMovementContexts
{
    public function __construct(private PaymentRuntime $runtime, private Access $access, private ReadSnapshot $snapshots,
        private CashReservationState $cashStates, private CashFundMovementState $movements, private RefundContexts $accounts) {}

    public function prepare(User $actor, CreateCashFundMovementData|ConfirmCashFundMovementData|CancelCashFundMovementData $input,
        bool $lock = false, string $connection = 'mysql_report'): CashFundMovementContext
    {
        $this->runtime->assertFull();
        if ($input instanceof CreateCashFundMovementData) {
            $observed = null;
            $siteId = $input->values['site_id'];
            $shiftId = $input->values['expected_shift_id'];
            $cashId = $input->values['cash_session_id'];
        } else {
            $observed = CashFundMovement::on($connection)
                ->select(['id', 'site_id', 'shift_id', 'cash_session_id', 'giver_id', 'recipient_id'])
                ->whereKey($input->values['movement_id'])->firstOrFail();
            $siteId = $observed->site_id;
            $shiftId = $observed->shift_id;
            $cashId = $observed->cash_session_id;
        }
        $this->authorize($actor, $input, $siteId, $observed?->giver_id, $observed?->recipient_id);
        [$shift, $cash, $epoch] = $this->base($siteId, $shiftId, $cashId, $lock, $connection);
        $discover = function () use ($cashId, $observed, $lock, $connection): array {
            $read = $lock ? 'mysql_report' : $connection;
            $cash = $this->cashStates->read($cashId, $read);
            $source = $observed === null ? null : $this->movements->read($observed->id, $read);

            return [$cash, $source, $source === null ? $cash->lockIds : RefundLockIds::merge($cash->lockIds, $source->lockIds)];
        };
        [$reservations, $source, $ids] = $lock ? $this->snapshots->run($discover) : $discover();
        $this->accounts->lockDiscoveredAccounts($actor, $ids, $lock, $connection);
        if ($lock) {
            $current = $this->cashStates->read($cashId, $connection, true);
            $currentSource = $observed === null ? null : $this->movements->read($observed->id, $connection, true);
            $currentIds = $currentSource === null ? $current->lockIds : RefundLockIds::merge($current->lockIds, $currentSource->lockIds);
            if ($current->fingerprint !== $reservations->fingerprint || $currentSource?->fingerprint !== $source?->fingerprint
                || ! Guard::same($currentIds, $ids)) {
                throw new DomainError('CASH_MOVEMENT_CONTEXT_CHANGED', 'Nguồn hoặc tiền đang dành đã đổi. Giữ nội dung và xem lại.', 409);
            }
            $reservations = $current;
            $source = $currentSource;
        }
        $this->authorize($actor, $input, $siteId, $source?->body['movement']['giver_id'], $source?->body['movement']['recipient_id']);
        if ($input instanceof CreateCashFundMovementData) {
            $recipient = User::on($connection)->whereKey($input->values['recipient_id'])->where('is_active', true)
                ->whereHas('sites', fn ($q) => $q->whereKey($siteId))->first();
            if (! $recipient || $recipient->id === $actor->id) {
                throw new DomainError('CASH_MOVEMENT_RECIPIENT_INVALID', 'Người nhận phải đang được phân công tại điểm và khác người giao.', 422);
            }
        }

        return new CashFundMovementContext($shift, $cash, $epoch, $reservations, $source);
    }

    /** @return array{Shift,CashSession,string} */
    private function base(string $siteId, string $shiftId, string $cashId, bool $lock, string $connection): array
    {
        $site = Site::on($connection)->whereKey($siteId)->when($lock, fn ($q) => $q->lockForUpdate())->firstOrFail();
        if (! $site->is_active || $site->opening_status !== 'READY_TO_OPERATE') {
            throw new DomainError('CASH_SITE_NOT_READY', 'Điểm chưa sẵn sàng vận hành.', 409);
        }
        $setting = SitePaymentSetting::on($connection)->where('site_id', $siteId)->when($lock, fn ($q) => $q->lockForUpdate())->first();
        $batch = $setting?->cutover_batch_id === null ? null : ReceivableCutoverBatch::on($connection)->whereKey($setting->cutover_batch_id)
            ->when($lock, fn ($q) => $q->lockForUpdate())->first();
        if (config('payments.enabled') !== true || ! $setting || ! $setting->enabled || ! $batch || $batch->site_id !== $siteId
            || $batch->state !== 'ACTIVE' || $setting->activation_epoch_id === null || $setting->activation_epoch_id !== $batch->activation_epoch_id) {
            throw new DomainError('PAYMENTS_SITE_NOT_ACTIVE', 'Điểm chưa được kích hoạt tài chính.', 409);
        }
        $shift = Shift::on($connection)->whereKey($shiftId)->where('site_id', $siteId)->when($lock, fn ($q) => $q->lockForUpdate())->firstOrFail();
        $cash = CashSession::on($connection)->whereKey($cashId)->where('site_id', $siteId)->where('shift_id', $shiftId)
            ->when($lock, fn ($q) => $q->lockForUpdate())->firstOrFail();
        if ($shift->status !== 'OPEN' || $shift->operating_mode !== 'STOCK_AND_CASH' || $cash->state !== 'OPEN'
            || $cash->business_period_id !== $shift->business_period_id) {
            throw new DomainError('CASH_SESSION_NOT_OPEN', 'Ca và phiên quỹ phải cùng đang mở để giao tiền.', 409);
        }

        return [$shift, $cash, $setting->activation_epoch_id];
    }

    private function authorize(User $actor, CreateCashFundMovementData|ConfirmCashFundMovementData|CancelCashFundMovementData $input,
        string $siteId, ?string $giver, ?string $recipient): void
    {
        $this->access->authorize($actor, 'cash.remit', $siteId);
        if ($input instanceof CreateCashFundMovementData) {
            $this->access->authorize($actor, 'cash.view', $siteId);
        } elseif ($input instanceof ConfirmCashFundMovementData) {
            if ($recipient !== $actor->id) {
                throw new DomainError('CASH_MOVEMENT_RECIPIENT_MISMATCH', 'Chỉ đúng người nhận được xác nhận tiền thực nhận.', 403);
            }
        } elseif ($giver !== $actor->id) {
            $this->access->authorize($actor, 'cash.view', $siteId);
            $this->access->authorize($actor, 'cash.handover.resolve', $siteId);
        }
    }
}
