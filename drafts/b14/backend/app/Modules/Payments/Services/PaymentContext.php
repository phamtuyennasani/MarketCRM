<?php

declare(strict_types=1);

namespace App\Modules\Payments\Services;

use App\Models\CashSession;
use App\Models\Customer;
use App\Models\CustomerSiteAccount;
use App\Models\Shift;
use App\Models\Site;
use App\Support\Errors\DomainError;
use Brick\Math\BigInteger;
use OverflowException;

/** Facts captured before stock locks, from one report snapshot or write transaction. */
final readonly class PaymentContext
{
    public string $debtBefore;

    public ?int $accountVersionBefore;

    public ?string $accountSequenceBefore;

    public string $cashBalanceBefore;

    public int $cashSessionVersionBefore;

    public string $cashSequenceBefore;

    public int $shiftVersionBefore;

    public string $shiftStatusBefore;

    public string $cashSessionStateBefore;

    public function __construct(
        public Site $site,
        public Shift $shift,
        public CashSession $session,
        public ?Customer $customer,
        public ?CustomerSiteAccount $account,
        public string $activationEpochId,
    ) {
        $this->debtBefore = $account?->balance ?? '0';
        $this->accountVersionBefore = $account?->version;
        $this->accountSequenceBefore = $account?->last_sequence;
        $this->cashBalanceBefore = $session->posted_balance;
        $this->cashSessionVersionBefore = $session->version;
        $this->cashSequenceBefore = $session->last_sequence;
        $this->shiftVersionBefore = $shift->version;
        $this->shiftStatusBefore = $shift->status;
        $this->cashSessionStateBefore = $session->state;
    }

    /** No cash projection is included in the public settlement DTO.
     * @return array<string,mixed>
     */
    public function preview(SettlementPlan $plan): array
    {
        return [...$plan->toArray(), 'account_id' => $this->account?->id, 'account_version' => $this->accountVersionBefore,
            'cash_session_id' => $this->session->id, 'cash_session_version' => $this->cashSessionVersionBefore];
    }

    /** @return array<string,mixed> */
    public function fingerprintFacts(SettlementPlan $plan): array
    {
        return [...$this->preview($plan), ...$this->identityFacts()];
    }

    /** Facts checked before calculating with a possibly stale account balance.
     * @return array<string,mixed>
     */
    public function identityFacts(): array
    {
        return ['site_id' => $this->site->id, 'shift_id' => $this->shift->id,
            'business_period_id' => $this->shift->business_period_id, 'operating_mode' => $this->shift->operating_mode,
            'activation_epoch_id' => $this->activationEpochId, 'cash_session_state' => $this->cashSessionStateBefore,
            'shift_version' => $this->shiftVersionBefore, 'shift_status' => $this->shiftStatusBefore,
            'cash_session_id' => $this->session->id, 'cash_session_version' => $this->cashSessionVersionBefore,
            'account_id' => $this->account?->id, 'account_version' => $this->accountVersionBefore, 'debt_before' => $this->debtBefore];
    }

    public function assertLimits(SettlementPlan $plan): void
    {
        try {
            $plan->assertCashCapacity($this->cashBalanceBefore);
        } catch (OverflowException) {
            throw new DomainError('PAYMENT_LIMIT_EXCEEDED', 'Khoản thu vượt giới hạn lưu tiền. Chưa có giao dịch được ghi.', 422,
                ['field' => 'amount_tendered']);
        }
        if ($plan->retainedAmount !== '0') {
            $this->assertNext($this->cashSequenceBefore, $this->cashSessionVersionBefore, 'cash_session');
        }
        if ($plan->debtAddedAtCheckout !== '0' || $plan->debtCollectionAmount !== '0') {
            if ($this->account === null || $this->accountVersionBefore === null || $this->accountSequenceBefore === null) {
                throw new DomainError('ACCOUNT_NOT_INITIALIZED', 'Khách chưa có tài khoản công nợ đã xác nhận tại điểm.');
            }
            $this->assertNext($this->accountSequenceBefore, $this->accountVersionBefore, 'account');
        }
    }

    private function assertNext(string $sequence, int $version, string $field): void
    {
        if (BigInteger::of($sequence)->isGreaterThanOrEqualTo('18446744073709551615') || $version >= 4294967295) {
            throw new DomainError('PAYMENT_LIMIT_EXCEEDED', 'Sổ đã đạt giới hạn phiên bản hoặc thứ tự; chưa ghi giao dịch.', 422,
                ['field' => $field]);
        }
    }
}
