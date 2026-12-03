<?php

namespace App\Modules\Receivables\Actions;

use App\Models\CashEvent;
use App\Models\CashSession;
use App\Models\Customer;
use App\Models\CustomerSiteAccount;
use App\Models\OpeningReceivable;
use App\Models\PaymentReceipt;
use App\Models\ReceivableAdjustment;
use App\Models\ReceivableEntry;
use App\Models\RequestResult;
use App\Models\SaleSettlementSnapshot;
use App\Models\Shift;
use App\Models\Site;
use App\Models\User;
use App\Modules\Identity\Access;
use App\Modules\Payments\LegacyOpeningBasis;
use App\Modules\Payments\PaymentRuntime;
use App\Modules\Receivables\Sources\ReceivableSourceRegistry;
use App\Support\Clock\Clock;
use App\Support\Decimal\Money;
use App\Support\Errors\DomainError;
use Brick\Math\BigInteger;
use Illuminate\Support\Facades\DB;
use LogicException;
use OverflowException;

/** Internal only: source identity is the entire command. No arbitrary delta/account input. */
final class PostEntry
{
    public function __construct(private ReceivableSourceRegistry $sources, private PaymentRuntime $runtime, private LegacyOpeningBasis $basis, private Access $access,
        private Clock $clock, private PostCorrectionEntry $corrections, private PostReturnDebtCancel $returns) {}

    public function postReturnDebtCancel(User $actor, string $resolutionId): ReceivableEntry
    {
        return $this->returns->post($actor, $resolutionId);
    }

    public function postCorrection(User $actor, string $effectId): ReceivableEntry
    {
        return $this->corrections->post($actor, $effectId);
    }

    public function post(User $actor, string $sourceType, string $sourceId): ReceivableEntry
    {
        $this->runtime->assertFull();
        if (DB::transactionLevel() < 1) {
            throw new LogicException('PostEntry requires the outer business transaction.');
        }
        $observed = $this->sources->source($sourceType, $sourceId);
        $site = Site::query()->whereKey($observed->site_id)->lockForUpdate()->firstOrFail();
        if (! $site->is_active) {
            throw new DomainError('RECEIVABLE_SITE_INACTIVE', 'Điểm bán không còn hoạt động.', 409);
        }
        if ($observed instanceof OpeningReceivable) {
            $batch = $this->basis->locked($site->id, $observed->cutover_batch_id);
            if (! $observed->cutoff_at->equalTo($batch->final_cutoff_at) || $observed->legacy_basis_fingerprint !== $batch->legacy_basis_fingerprint) {
                throw new DomainError('RECEIVABLE_LEGACY_BASIS_CHANGED', 'Căn cứ nợ đầu đã thay đổi.', 409);
            }
            $this->access->authorize($actor, 'receivables.initialize', $site->id);
        } elseif ($observed instanceof ReceivableAdjustment) {
            $this->runtime->active($site->id);
            $this->access->authorize($actor, 'receivables.adjust', $site->id);
            $shift = Shift::query()->whereKey($observed->shift_id)->lockForUpdate()->firstOrFail();
            if ($shift->site_id !== $site->id || $shift->business_period_id !== $observed->business_period_id || $shift->status !== 'OPEN' || $shift->operating_mode !== 'STOCK_AND_CASH') {
                throw new DomainError('RECEIVABLE_SHIFT_INVALID', 'Điều chỉnh cần ca tiền đang mở tại đúng điểm và kỳ.', 409);
            }
        } else {
            $this->runtime->active($site->id);
            $this->access->authorize($actor, 'payments.view', $site->id);
            $this->access->authorize($actor, 'payments.receive', $site->id);
            if ($observed instanceof SaleSettlementSnapshot || $observed->kind === 'CHECKOUT') {
                $this->access->authorize($actor, 'sales.view', $site->id);
                $this->access->authorize($actor, 'sales.create', $site->id);
            }
            $shift = Shift::query()->whereKey($observed->shift_id)->lockForUpdate()->firstOrFail();
            $session = CashSession::query()->whereKey($observed->cash_session_id)->lockForUpdate()->firstOrFail();
            if ($shift->site_id !== $site->id || $shift->business_period_id !== $observed->business_period_id || $shift->status !== 'OPEN'
                || $shift->operating_mode !== 'STOCK_AND_CASH' || $session->site_id !== $site->id || $session->shift_id !== $shift->id
                || $session->business_period_id !== $shift->business_period_id || $session->expected_operating_mode !== 'STOCK_AND_CASH' || $session->state !== 'OPEN') {
                throw new DomainError('PAYMENT_SHIFT_NOT_OPEN', 'Nguồn thanh toán cần ca và phiên quỹ đang mở đúng điểm/kỳ.', 409);
            }
            Customer::query()->whereKey($observed->customer_id)->lockForUpdate()->firstOrFail();
        }
        $account = CustomerSiteAccount::query()->whereKey($observed->account_id)->lockForUpdate()->firstOrFail();
        $source = $this->sources->source($sourceType, $sourceId, true);
        $descriptor = $source instanceof PaymentReceipt || $source instanceof SaleSettlementSnapshot ? $this->sources->descriptor($actor, $source) : null;
        $operation = $descriptor['operation'] ?? ($source instanceof OpeningReceivable ? PostOpeningReceivable::OPERATION : PostReceivableAdjustment::OPERATION);
        $sourceActor = $source instanceof SaleSettlementSnapshot ? $source->actor_id : $source->posted_by;
        $claimed = $source->request_result_id === null ? null : RequestResult::query()->whereKey($source->request_result_id)
            ->where('operation', $operation)->where('actor_user_id', $actor->id)->where('site_id', $site->id)
            ->whereNull('posted_at')->whereNull('result_reference')->whereNull('result_payload')->first();
        if ($source->status !== 'POSTING' || $sourceActor !== $actor->id || $source->account_id !== $account->id
            || $source->customer_id !== $account->customer_id || $source->site_id !== $account->site_id || $source->site_id !== $site->id
            || $source->getRawOriginal() !== $observed->getRawOriginal() || $claimed === null) {
            throw new DomainError('RECEIVABLE_SOURCE_INVALID', 'Nguồn công nợ không còn đúng trạng thái, tài khoản hoặc người ghi sổ.', 409);
        }
        if (ReceivableEntry::query()->where('source_type', $sourceType)->where('source_id', $sourceId)->exists()) {
            throw new DomainError('RECEIVABLE_SOURCE_ALREADY_POSTED', 'Nguồn đã được ghi sổ. Hãy tra lại kết quả yêu cầu gốc.', 409);
        }
        if ($source instanceof OpeningReceivable) {
            if ($account->initialization_status !== 'NOT_INITIALIZED' || $account->last_sequence !== '0'
                || ! Money::of($account->balance)->isZero() || ReceivableEntry::query()->where('account_id', $account->id)->exists()) {
                throw new DomainError('RECEIVABLE_ALREADY_INITIALIZED', 'Tài khoản đã được khởi tạo; không được nhập nợ đầu lần nữa.', 409);
            }
        } elseif ($account->initialization_status !== 'READY' || ($source instanceof ReceivableAdjustment && $source->approver_id !== $actor->id)) {
            throw new DomainError('RECEIVABLE_NOT_INITIALIZED', 'Tài khoản chưa được xác nhận nợ đầu hoặc thiếu phê duyệt.', 409);
        }
        $leg = $descriptor ?? $this->sources->leg($source);
        $delta = Money::of($leg['signed_amount']);
        if ($source instanceof PaymentReceipt || $source instanceof SaleSettlementSnapshot) {
            if ($delta->isZero() || $source->debt_before !== $account->balance || $source->account_version_before !== $account->version) {
                throw new DomainError('PAYMENT_ACCOUNT_CHANGED', 'Nguồn không còn khớp dư nợ/phiên bản hiện tại hoặc không có phát sinh cần ghi.', 409);
            }
            $receipt = $source instanceof PaymentReceipt ? $source : ($descriptor['receipt'] ?? null);
            if ($receipt !== null && ! CashEvent::query()->where('source_type', 'PAYMENT_RECEIPT')->where('source_id', $receipt->id)
                ->where('payment_receipt_id', $receipt->id)->where('event_type', 'CUSTOMER_RECEIPT')->exists()) {
                throw new DomainError('PAYMENT_CASH_PREDECESSOR_MISSING', 'Phải ghi khoản thực thu có nguồn trước khi ghi chân công nợ liên quan.', 409);
            }
        }
        $before = Money::of($account->balance);
        try {
            $after = $before->plus($delta);
        } catch (OverflowException) {
            throw new DomainError('RECEIVABLE_AMOUNT_LIMIT', 'Dư nợ vượt giới hạn lưu.', 422);
        }
        if ($after->isNegative() || ($source instanceof ReceivableAdjustment && $delta->isZero()) || ($source instanceof OpeningReceivable && $delta->isNegative())) {
            throw new DomainError('RECEIVABLE_AMOUNT_INVALID', 'Số giảm không được vượt nợ hiện có và điều chỉnh phải khác 0.', 409);
        }
        if ($account->version >= 4294967295 || BigInteger::of($account->last_sequence)->isGreaterThanOrEqualTo('18446744073709551615')) {
            throw new DomainError('RECEIVABLE_SEQUENCE_LIMIT', 'Tài khoản vượt giới hạn phiên bản hoặc thứ tự ghi sổ.', 422);
        }
        if (($source instanceof PaymentReceipt || $source instanceof SaleSettlementSnapshot)
            && ($after->toString() !== $source->debt_after || $source->account_version_after !== $account->version + 1)) {
            throw new DomainError('PAYMENT_ACCOUNT_PROJECTION_MISMATCH', 'Dư nợ/phiên bản sau ghi không khớp nguồn thanh toán.', 409);
        }
        $sequence = BigInteger::of($account->last_sequence)->plus(1)->__toString();
        $entry = ReceivableEntry::query()->create([
            'account_id' => $account->id, 'customer_id' => $account->customer_id, 'site_id' => $account->site_id,
            'sequence' => $sequence, 'entry_type' => $leg['entry_type'], 'signed_amount' => $delta->toString(),
            'balance_before' => $before->toString(), 'balance_after' => $after->toString(), 'source_type' => $sourceType,
            'source_id' => $source->id, 'source_leg' => $leg['source_leg'], $leg['typed_column'] => $source->id,
            'actor_id' => $actor->id, 'shift_id' => $source instanceof OpeningReceivable ? null : $source->shift_id,
            'business_period_id' => $source instanceof OpeningReceivable ? null : $source->business_period_id, 'posted_at' => $this->clock->now(),
        ]);
        $projection = ['balance' => $after->toString(), 'last_sequence' => $sequence, 'version' => $account->version + 1];
        if ($source instanceof OpeningReceivable) {
            $projection += ['initialization_status' => 'READY', 'initialization_origin' => 'LEGACY_OPENING',
                'initialized_by' => $actor->id, 'initialized_at' => $this->clock->now(), 'cutover_batch_id' => $source->cutover_batch_id,
                'opening_receivable_id' => $source->id];
        }
        $account->fill($projection)->save();

        return $entry;
    }
}
