<?php

declare(strict_types=1);

namespace App\Modules\Payments\Refunds\Services;

use App\Models\CashSession;
use App\Models\Customer;
use App\Models\CustomerSiteAccount;
use App\Models\ReceivableCutoverBatch;
use App\Models\RefundObligation;
use App\Models\RefundPayoutIntent;
use App\Models\ReturnFinancialResolution;
use App\Models\SaleCorrection;
use App\Models\SaleReturn;
use App\Models\Shift;
use App\Models\Site;
use App\Models\SitePaymentSetting;
use App\Models\User;
use App\Modules\Identity\Access;
use App\Modules\Inventory\Queries\ReadSnapshot;
use App\Modules\Payments\Refunds\Data\PayoutIntentData;
use App\Modules\Payments\Refunds\Data\RefundLockIds;
use App\Modules\Payments\Refunds\Data\ReturnApprovalData;
use App\Modules\Payments\Refunds\Data\ReturnRegistrationData;
use App\Modules\Payments\Refunds\Support\RefundGuard as Guard;
use App\Support\Errors\DomainError;

/** Site -> settings -> shift/cash -> sorted customers/accounts -> complete source graph. */
final class RefundContexts
{
    public function __construct(private Access $access, private ReadSnapshot $snapshots,
        private ReturnFinancialState $returns, private RefundObligationState $obligations,
        private CashReservationState $reservations, private PrepareReturnResolutionFacts $approvalFacts) {}

    /** @return array{Site,Shift,CashSession,string} */
    public function open(User $actor, string $siteId, string $shiftId, string $permission, bool $lock, string $connection): array
    {
        return $this->base($actor, $siteId, $shiftId, $permission, $lock, $connection);
    }

    /** @param array<string,mixed> $ids
     * @return array<string,CustomerSiteAccount>
     */
    public function lockDiscoveredAccounts(User $actor, array $ids, bool $lock, string $connection): array
    {
        return $this->accounts($actor, $ids, $lock, $connection, false);
    }

    public function approval(User $actor, ReturnApprovalData $approval, bool $lock = false, string $connection = 'mysql_report'): RefundContext
    {
        $input = $approval->values;
        $observed = ReturnFinancialResolution::on($connection)->select(['id', 'site_id'])->whereKey($input['resolution_id'])->firstOrFail();
        [$site, $shift, $cash, $epoch] = $this->base($actor, $observed->site_id, $input['expected_shift_id'], 'refund.approve', $lock, $connection);
        $this->access->authorize($actor, 'sales.view', $site->id);
        $discover = function () use ($observed, $approval, $connection, $lock): array {
            $read = $lock ? 'mysql_report' : $connection;
            $source = $this->returns->read($observed->id, $read);

            return [$source, RefundLockIds::merge($source->lockIds, $this->approvalFacts->discovery($source, $approval, $read)),
                $this->approvalFacts->evidence($source, $approval, $read)];
        };
        [$source, $ids, $evidence] = $lock ? $this->snapshots->run($discover) : $discover();
        $accounts = $this->accounts($actor, $ids, $lock, $connection, true);
        if ($lock) {
            $current = $this->returns->read($observed->id, $connection, true);
            $currentIds = RefundLockIds::merge($current->lockIds, $this->approvalFacts->discovery($current, $approval, $connection));
            $this->unchanged($source->fingerprint, $current->fingerprint, $ids, $currentIds);
            $currentEvidence = $this->approvalFacts->evidence($current, $approval, $connection, true);
            if (! Guard::same($evidence, $currentEvidence)) {
                throw new DomainError('REFUND_CONTEXT_CHANGED', 'Chứng cứ đối chiếu đã thay đổi. Giữ nội dung và xem trước lại.', 409);
            }
            $evidence = $currentEvidence;
            $source = $current;
        }
        if (($source->body['resolution']['settlement_policy'] ?? 'LEGACY_MANUAL_SPLIT') !== 'LEGACY_MANUAL_SPLIT') {
            throw new DomainError('RETURN_RESOLUTION_CHANGED', 'Phiếu trả đã tự động quyết toán theo quy tắc cấn nợ trước và không duyệt thủ công lại.', 409);
        }
        if ($source->body['resolution']['version'] !== $input['expected_version']) {
            throw new DomainError('RETURN_RESOLUTION_CHANGED', 'Quyết định đã thay đổi. Giữ nội dung và xem trước lại.', 409);
        }
        $this->authorize($actor, $site->id, 'refund.approve');
        $this->access->authorize($actor, 'sales.view', $site->id);

        return new RefundContext($site, $shift, $cash, $epoch, $source, $accounts, evidence: $evidence);
    }

    public function registration(User $actor, ReturnRegistrationData $registration, bool $lock = false, string $connection = 'mysql_report'): RefundContext
    {
        $input = $registration->values;
        $observed = $input['source_kind'] === 'RETURN'
            ? SaleReturn::on($connection)->select(['id', 'site_id'])->whereKey($input['source_id'])->firstOrFail()
            : SaleCorrection::on($connection)->select(['id', 'site_id'])->whereKey($input['source_id'])->where('type', 'VOID')->firstOrFail();
        [$site, $shift, $cash, $epoch] = $this->base($actor, $observed->site_id, $input['expected_shift_id'], 'refund.approve', $lock, $connection);
        $this->access->authorize($actor, 'sales.view', $site->id);
        $discover = fn () => $this->returns->registration($input['source_kind'], $observed->id, $lock ? 'mysql_report' : $connection);
        $source = $lock ? $this->snapshots->run($discover) : $discover();
        $accounts = $this->accounts($actor, $source->lockIds, $lock, $connection, true);
        if ($lock) {
            $current = $this->returns->registration($input['source_kind'], $observed->id, $connection, true);
            $this->unchanged($source->fingerprint, $current->fingerprint, $source->lockIds, $current->lockIds);
            $source = $current;
        }
        if ($source->body['source_version'] !== $input['expected_source_version']
            || ! hash_equals($source->body['source_fingerprint'], $input['expected_source_fingerprint'])) {
            throw new DomainError('RETURN_SOURCE_CHANGED', 'Chứng từ kho đã thay đổi. Xem lại trước khi lập yêu cầu duyệt.', 409);
        }
        $this->authorize($actor, $site->id, 'refund.approve');

        return new RefundContext($site, $shift, $cash, $epoch, $source, $accounts);
    }

    public function intent(User $actor, PayoutIntentData $input, bool $lock = false, string $connection = 'mysql_report'): RefundContext
    {
        return $this->payout($actor, $input->values['obligation_id'], $input->values['expected_shift_id'], 'refund.pay', $lock, $connection);
    }

    public function finalize(User $actor, string $intentId, bool $cancel, bool $lock = false, string $connection = 'mysql_report'): RefundContext
    {
        $intent = RefundPayoutIntent::on($connection)->select(['id', 'site_id', 'cashier_id', 'shift_id', 'obligation_id', 'cash_session_id'])
            ->whereKey($intentId)->firstOrFail();
        if (! $cancel && $intent->cashier_id !== $actor->id) {
            throw new DomainError('REFUND_CASHIER_MISMATCH', 'Chỉ người đã nhận giao tiền được xác nhận thực chi.', 403);
        }
        $permission = $cancel && $intent->cashier_id !== $actor->id ? 'refund.approve' : 'refund.pay';
        // An approver may cancel their own intent even after refund.pay was revoked.
        if ($cancel && ! $this->access->allows($actor, $permission, $intent->site_id)) {
            $permission = 'refund.approve';
        }
        $context = $this->payout($actor, $intent->obligation_id, $intent->shift_id, $permission, $lock, $connection);
        if ($context->cash->id !== $intent->cash_session_id) {
            throw new DomainError('REFUND_INTENT_SCOPE_MISMATCH', 'Lần giao tiền không thuộc phiên quỹ đang xử lý.', 409);
        }

        return $context;
    }

    private function payout(User $actor, string $obligationId, string $shiftId, string $permission, bool $lock, string $connection): RefundContext
    {
        $observed = RefundObligation::on($connection)->select(['id', 'site_id'])->whereKey($obligationId)->firstOrFail();
        [$site, $shift, $cash, $epoch] = $this->base($actor, $observed->site_id, $shiftId, $permission, $lock, $connection);
        $discover = function () use ($obligationId, $cash, $lock, $connection): array {
            $read = $lock ? 'mysql_report' : $connection;
            $source = $this->obligations->read($obligationId, $read);
            $reservations = $this->reservations->read($cash->id, $read);

            return [$source, $reservations, RefundLockIds::merge($source->lockIds, $reservations->lockIds)];
        };
        [$source, $reservations, $ids] = $lock ? $this->snapshots->run($discover) : $discover();
        // Locking a private historical account is not permission to expose its profile.
        $accounts = $this->accounts($actor, $ids, $lock, $connection, false);
        if ($lock) {
            $current = $this->obligations->read($obligationId, $connection, true);
            $currentReservations = $this->reservations->read($cash->id, $connection, true);
            $currentIds = RefundLockIds::merge($current->lockIds, $currentReservations->lockIds);
            $this->unchanged($source->fingerprint, $current->fingerprint, $ids, $currentIds);
            $this->unchanged($reservations->fingerprint, $currentReservations->fingerprint, $ids, $currentIds);
            $source = $current;
            $reservations = $currentReservations;
        }
        $this->authorize($actor, $site->id, $permission);

        return new RefundContext($site, $shift, $cash, $epoch, $source, $accounts, $reservations);
    }

    /** @return array{Site,Shift,CashSession,string} */
    private function base(User $actor, string $siteId, string $shiftId, string $permission, bool $lock, string $connection): array
    {
        $this->authorize($actor, $siteId, $permission);
        $site = Site::on($connection)->whereKey($siteId)->when($lock, fn ($q) => $q->lockForUpdate())->firstOrFail();
        if (! $site->is_active || $site->opening_status !== 'READY_TO_OPERATE') {
            throw new DomainError('STOCK_SITE_NOT_READY', 'Điểm chưa sẵn sàng vận hành.', 409);
        }
        $setting = SitePaymentSetting::on($connection)->where('site_id', $siteId)->when($lock, fn ($q) => $q->lockForUpdate())->first();
        $batch = $setting?->cutover_batch_id === null ? null : ReceivableCutoverBatch::on($connection)
            ->whereKey($setting->cutover_batch_id)->when($lock, fn ($q) => $q->lockForUpdate())->first();
        if ($batch?->state === 'LEGACY_FROZEN') {
            throw new DomainError('PAYMENTS_LEGACY_FROZEN', 'Điểm đang khóa chuyển sổ.', 409);
        }
        if (config('payments.enabled') !== true) {
            throw new DomainError('PAYMENTS_NOT_ENABLED', 'Nghiệp vụ tiền chưa được cho phép vận hành.', 409);
        }
        if (! $setting || ! $setting->enabled || ! $batch || $batch->site_id !== $siteId || $batch->state !== 'ACTIVE'
            || $setting->activation_epoch_id === null || $setting->activation_epoch_id !== $batch->activation_epoch_id) {
            throw new DomainError('PAYMENTS_SITE_NOT_ACTIVE', 'Điểm chưa được kích hoạt tài chính.', 409);
        }
        $shift = Shift::on($connection)->whereKey($shiftId)->where('site_id', $siteId)->when($lock, fn ($q) => $q->lockForUpdate())->first();
        if (! $shift || $shift->status !== 'OPEN') {
            throw new DomainError(match ($shift?->status) {
                'COUNTING' => 'SHIFT_COUNTING', 'CLOSED' => 'SHIFT_CLOSED', default => 'SHIFT_NOT_OPEN',
            }, 'Ca xử lý không còn mở.', 409);
        }
        if ($shift->operating_mode !== 'STOCK_AND_CASH') {
            throw new DomainError('OPERATING_MODE_UNSUPPORTED', 'Hoàn tiền cần ca tiền đang mở.', 409);
        }
        $cash = CashSession::on($connection)->where('shift_id', $shiftId)->where('site_id', $siteId)
            ->where('business_period_id', $shift->business_period_id)->when($lock, fn ($q) => $q->lockForUpdate())->first();
        if (! $cash || $cash->state !== 'OPEN') {
            throw new DomainError(match ($cash?->state) {
                'COUNTING' => 'CASH_SESSION_COUNTING', 'CLOSED' => 'CASH_SESSION_CLOSED', default => 'CASH_SESSION_NOT_OPEN',
            }, 'Phiên quỹ xử lý không còn mở.', 409);
        }
        $this->authorize($actor, $siteId, $permission);

        return [$site, $shift, $cash, $setting->activation_epoch_id];
    }

    /** @param array<string,mixed> $ids
     * @return array<string,CustomerSiteAccount>
     */
    private function accounts(User $actor, array $ids, bool $lock, string $connection, bool $requireProfile): array
    {
        $ids = RefundLockIds::normalize($ids);
        if ($requireProfile && $ids['customer_ids'] !== []) {
            $this->access->authorize($actor, 'customers.view', $ids['site_id']);
        }
        $customers = Customer::on($connection)->whereIn('id', $ids['customer_ids'])->orderBy('id')
            ->when($lock, fn ($q) => $q->lockForUpdate())->get();
        Guard::check($customers->count() === count($ids['customer_ids']), 'REFUND_CUSTOMER_MISSING');
        $accounts = CustomerSiteAccount::on($connection)->whereIn('id', $ids['account_ids'])->orderBy('id')
            ->when($lock, fn ($q) => $q->lockForUpdate())->get();
        Guard::check($accounts->count() === count($ids['account_ids']), 'REFUND_ACCOUNT_MISSING');
        $result = [];
        foreach ($accounts as $account) {
            Guard::check($account->site_id === $ids['site_id'] && in_array($account->customer_id, $ids['customer_ids'], true), 'REFUND_ACCOUNT_SCOPE');
            if ($account->initialization_status !== 'READY') {
                throw new DomainError('ACCOUNT_NOT_INITIALIZED', 'Tài khoản khách tại điểm chưa được xác nhận nợ đầu.', 409);
            }
            $result[$account->id] = $account;
        }

        return $result;
    }

    /** @param array<string,mixed> $beforeIds
     * @param  array<string,mixed>  $afterIds
     */
    private function unchanged(string $before, string $after, array $beforeIds, array $afterIds): void
    {
        if (! hash_equals($before, $after) || ! Guard::same($beforeIds, $afterIds)) {
            throw new DomainError('REFUND_CONTEXT_CHANGED', 'Nguồn hoặc phần tiền đang dành đã đổi. Xem trước lại.', 409);
        }
    }

    private function authorize(User $actor, string $siteId, string $permission): void
    {
        $this->access->authorize($actor, 'payments.view', $siteId);
        $this->access->authorize($actor, $permission, $siteId);
    }
}
