<?php

declare(strict_types=1);

namespace App\Modules\Payments\Corrections\Services;

use App\Models\CashSession;
use App\Models\Customer;
use App\Models\CustomerSiteAccount;
use App\Models\PaymentReceipt;
use App\Models\ReceivableCutoverBatch;
use App\Models\Shift;
use App\Models\Site;
use App\Models\SitePaymentSetting;
use App\Models\User;
use App\Modules\Identity\Access;
use App\Modules\Inventory\Queries\ReadSnapshot;
use App\Modules\Payments\Corrections\Data\CorrectionRequestData;
use App\Modules\Payments\Corrections\Data\EffectiveReceiptSnapshot;
use App\Modules\Payments\PaymentRuntime;
use App\Modules\Payments\Refunds\Data\CashReservationSnapshot;
use App\Modules\Payments\Refunds\Services\CashReservationState;
use App\Modules\Payments\Refunds\Services\ReturnFinancialState;
use App\Modules\Payments\Refunds\Support\RefundGuard;
use App\Support\Errors\DomainError;
use Illuminate\Support\Facades\DB;

/** Internal context. Caller owns either ReadSnapshot or CommandRunner's outer transaction. */
final class CorrectionContexts
{
    public function __construct(private PaymentRuntime $runtime, private Access $access,
        private ReadSnapshot $snapshots, private EffectiveReceiptState $effective, private CashReservationState $reservations,
        private ReturnFinancialState $returns) {}

    public function prepare(User $actor, CorrectionRequestData $request, bool $lock = false,
        string $connection = 'mysql_report', ?string $expectedShiftId = null): CorrectionContext
    {
        $this->runtime->assertFull();
        $input = $request->values;
        $receipt = PaymentReceipt::on($connection)->whereKey($input['receipt_id'])->firstOrFail();
        $this->authorize($actor, $receipt);
        if ($input['evidence_refs'] !== []) {
            throw new DomainError('CORRECTION_EVIDENCE_NOT_SUPPORTED', 'Chưa hỗ trợ tệp chứng cứ tài chính. Ghi rõ căn cứ đối chiếu trong lý do và gửi danh sách tệp rỗng.', 422);
        }
        $site = Site::on($connection)->whereKey($receipt->site_id)->when($lock, fn ($q) => $q->lockForUpdate())->firstOrFail();
        if (! $site->is_active || $site->opening_status !== 'READY_TO_OPERATE') {
            throw new DomainError('STOCK_SITE_NOT_READY', 'Điểm chưa sẵn sàng vận hành.');
        }
        $setting = SitePaymentSetting::on($connection)->where('site_id', $site->id)->when($lock, fn ($q) => $q->lockForUpdate())->first();
        $batch = $setting?->cutover_batch_id === null ? null : ReceivableCutoverBatch::on($connection)
            ->whereKey($setting->cutover_batch_id)->when($lock, fn ($q) => $q->lockForUpdate())->first();
        if ($batch?->state === 'LEGACY_FROZEN') {
            throw new DomainError('PAYMENTS_LEGACY_FROZEN', 'Điểm đang khóa chuyển sổ; chưa thể sửa khoản thu.');
        }
        if (config('payments.enabled') !== true) {
            throw new DomainError('PAYMENTS_NOT_ENABLED', 'Nghiệp vụ tiền chưa được cho phép vận hành.');
        }
        if (! $setting || ! $setting->enabled || ! $batch || $batch->site_id !== $site->id || $batch->state !== 'ACTIVE'
            || $setting->activation_epoch_id === null || $setting->activation_epoch_id !== $batch->activation_epoch_id) {
            throw new DomainError('PAYMENTS_SITE_NOT_ACTIVE', 'Điểm chưa được kích hoạt tài chính.');
        }
        $shift = Shift::on($connection)->whereKey($expectedShiftId ?? $input['expected_shift_id'])->where('site_id', $site->id)
            ->when($lock, fn ($q) => $q->lockForUpdate())->first();
        if (! $shift || $shift->status !== 'OPEN') {
            throw new DomainError(match ($shift?->status) {
                'COUNTING' => 'SHIFT_COUNTING', 'CLOSED' => 'SHIFT_CLOSED', default => 'SHIFT_NOT_OPEN',
            }, 'Ca xử lý không còn mở. Giữ yêu cầu và xem lại ca.');
        }
        if ($shift->operating_mode !== 'STOCK_AND_CASH') {
            throw new DomainError('OPERATING_MODE_UNSUPPORTED', 'Sửa khoản thu cần ca tiền.');
        }
        $cash = CashSession::on($connection)->where('shift_id', $shift->id)->where('site_id', $site->id)
            ->where('business_period_id', $shift->business_period_id)->when($lock, fn ($q) => $q->lockForUpdate())->first();
        if (! $cash || $cash->state !== 'OPEN') {
            throw new DomainError(match ($cash?->state) {
                'COUNTING' => 'CASH_SESSION_COUNTING', 'CLOSED' => 'CASH_SESSION_CLOSED', default => 'CASH_SESSION_NOT_OPEN',
            }, 'Phiên quỹ xử lý không còn mở.');
        }
        // ACL reads can create an old RR snapshot before a Site wait. Discover on
        // a fresh, independent report snapshot after owning Site, never by locking root first.
        $discovered = $lock
            ? $this->snapshots->run(fn (): array => $this->discover($receipt, $request, 'mysql_report', $cash->id))
            : $this->discover($receipt, $request, $connection, $cash->id);
        if ($discovered['original_cash_state'] === 'OPEN' && $receipt->cash_session_id !== $cash->id) {
            throw new DomainError('CORRECTION_SOURCE_SESSION_NOT_CURRENT', 'Quỹ nguồn còn mở nhưng không phải ca xử lý hiện tại.');
        }
        $accounts = [];
        $customerIds = array_values(array_unique(array_column($discovered['accounts'], 'customer_id')));
        sort($customerIds, SORT_STRING);
        if ($customerIds !== []) {
            $this->access->authorize($actor, 'customers.view', $site->id);
            $customers = Customer::on($connection)->whereIn('id', $customerIds)->orderBy('id')
                ->when($lock, fn ($q) => $q->lockForUpdate())->get();
            if ($customers->count() !== count($customerIds) || $customers->contains(fn (Customer $c): bool => $c->type !== 'WHOLESALE')) {
                throw new DomainError('CORRECTION_CUSTOMER_INVALID', 'Phần thu nợ phải thuộc hồ sơ khách sỉ hợp lệ.', 422);
            }
        }
        $accountIds = array_column($discovered['accounts'], 'id');
        sort($accountIds, SORT_STRING);
        foreach (CustomerSiteAccount::on($connection)->whereIn('id', $accountIds)->orderBy('id')
            ->when($lock, fn ($q) => $q->lockForUpdate())->get() as $account) {
            if ($account->site_id !== $site->id || $account->initialization_status !== 'READY') {
                throw new DomainError('ACCOUNT_NOT_INITIALIZED', 'Tài khoản khách tại điểm chưa được xác nhận nợ đầu.');
            }
            $accounts[$account->id] = $account;
        }
        if (count($accounts) !== count($accountIds)) {
            throw new DomainError('ACCOUNT_NOT_INITIALIZED', 'Không tìm thấy đầy đủ tài khoản nguồn tại điểm.');
        }
        if ($lock) {
            $receipt = PaymentReceipt::on($connection)->whereKey($receipt->id)->lockForUpdate()->firstOrFail();
        }
        $source = $lock ? $this->effective->read($receipt->id, $connection, lock: true) : $discovered['source'];
        $reservations = $lock ? $this->reservations->read($cash->id, $connection, true) : $discovered['reservations'];
        $returnDecisions = $lock ? $this->returnDecisions($receipt, $connection, true) : $discovered['return_decisions'];
        if ($source->fingerprint !== $discovered['source']->fingerprint || $source->progressionFingerprint !== $discovered['source']->progressionFingerprint
            || $source->body['source_version'] !== $input['expected_source_version'] || $reservations->fingerprint !== $discovered['reservations']->fingerprint
            || ! RefundGuard::same($returnDecisions, $discovered['return_decisions'])) {
            throw new DomainError('CORRECTION_SOURCE_VERSION_CONFLICT', 'Nguồn đã có bản sửa khác. Xem lại phiên bản đang hiệu lực.');
        }
        $this->authorize($actor, $receipt);

        return new CorrectionContext($site, $shift, $cash, $receipt, $source, $accounts,
            $setting->activation_epoch_id, $discovered['original_cash_state'], $reservations, $returnDecisions);
    }

    /** @return array{source:EffectiveReceiptSnapshot,accounts:list<array{id:string,customer_id:string}>,original_cash_state:string,reservations:CashReservationSnapshot,return_decisions:list<array<string,mixed>>} */
    private function discover(PaymentReceipt $receipt, CorrectionRequestData $request, string $connection, string $cashId): array
    {
        $source = $this->effective->read($receipt->id, $connection);
        $reservations = $this->reservations->read($cashId, $connection);
        $returnDecisions = $this->returnDecisions($receipt, $connection);
        $returnAccountIds = [];
        foreach ($returnDecisions as $decision) {
            $returnAccountIds = [...$returnAccountIds, ...$decision['lock_ids']['account_ids']];
        }
        $db = DB::connection($connection);
        $ids = array_values(array_unique(array_filter([$receipt->account_id,
            ...$db->table('settlement_correction_account_effects')->where('receipt_id', $receipt->id)->pluck('account_id')->all(),
            ...$db->table('settlement_correction_segments')->where('receipt_id', $receipt->id)->pluck('account_id')->all(),
            ...$reservations->lockIds['account_ids'],
            ...$returnAccountIds,
        ])));
        $query = CustomerSiteAccount::on($connection)->where('site_id', $receipt->site_id)
            ->where(function ($q) use ($ids, $request): void {
                $q->whereIn('id', $ids);
                if ($request->values['kind'] === 'CUSTOMER') {
                    $q->orWhere('customer_id', $request->values['correct_customer_id']);
                }
            })->orderBy('id');
        $accounts = $query->get();
        if (array_diff($ids, $accounts->pluck('id')->all()) !== []
            || ($request->values['kind'] === 'CUSTOMER' && ! $accounts->contains('customer_id', $request->values['correct_customer_id']))) {
            throw new DomainError('ACCOUNT_NOT_INITIALIZED', 'Tài khoản nguồn hoặc khách đúng chưa sẵn sàng tại điểm.');
        }
        $original = CashSession::on($connection)->whereKey($receipt->cash_session_id)->where('site_id', $receipt->site_id)->first();
        if (! $original || ! in_array($original->state, ['OPEN', 'CLOSED'], true)) {
            throw new DomainError('CASH_SESSION_COUNTING', 'Quỹ nguồn đang kiểm đếm hoặc thiếu dữ liệu; xem lại sau khi chốt.');
        }

        return ['source' => $source, 'accounts' => array_values($accounts->map(fn (CustomerSiteAccount $a): array => [
            'id' => $a->id, 'customer_id' => $a->customer_id,
        ])->all()), 'original_cash_state' => $original->state, 'reservations' => $reservations,
            'return_decisions' => $returnDecisions];
    }

    /** @return list<array<string,mixed>> */
    private function returnDecisions(PaymentReceipt $receipt, string $connection, bool $lock = false): array
    {
        if ($receipt->sale_id === null) {
            return [];
        }
        $rows = DB::connection($connection)->table('return_financial_resolutions')->where('sale_id', $receipt->sale_id)
            ->where('site_id', $receipt->site_id)->orderBy('id')->when($lock, fn ($q) => $q->lockForUpdate())->get();
        $result = [];
        foreach ($rows as $row) {
            $state = $this->returns->read($row->id, $connection, $lock);
            $header = $state->body['resolution'];
            if ($header['status'] === 'PENDING_REVIEW') {
                continue;
            }
            $result[] = ['id' => $header['id'], 'fingerprint' => $state->fingerprint, 'lock_ids' => $state->lockIds, 'debt_cancel_amount' => $header['debt_cancel_amount'],
                'paid_amount' => $state->body['obligation']['current']['paid_amount'] ?? '0',
                'reserved_amount' => $state->body['obligation']['current']['reserved_amount'] ?? '0'];
        }

        return $result;
    }

    private function authorize(User $actor, PaymentReceipt $receipt): void
    {
        $this->access->authorize($actor, 'payments.view', $receipt->site_id);
        $this->access->authorize($actor, 'payments.correct', $receipt->site_id);
        if ($receipt->kind === 'CHECKOUT') {
            $this->access->authorize($actor, 'sales.view', $receipt->site_id);
        }
    }
}
