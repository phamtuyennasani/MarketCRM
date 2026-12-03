<?php

namespace App\Modules\Payments;

use App\Models\CustomerSiteAccount;
use App\Models\Sale;
use App\Models\SaleSettlementSnapshot;
use App\Models\User;
use App\Modules\Identity\Access;
use App\Modules\Payments\Contracts\PaymentInformation;
use App\Support\Decimal\Money;
use App\Support\Errors\DomainError;
use LogicException;

final class FullPaymentInformation implements PaymentInformation
{
    public function __construct(private PaymentRuntime $runtime, private Access $access) {}

    public function saleStatus(Sale $sale, ?User $actor = null): string
    {
        if (config('crm.schema_profile') !== 'full' || $sale->shift->operating_mode === 'STOCK_ONLY') {
            return 'UNKNOWN_PRE_CUTOVER';
        }
        if ($actor === null) {
            throw new LogicException('Money sale information requires a current authorized reader.');
        }

        return $this->saleSummary($actor, $sale)['payment_status_at_checkout'];
    }

    public function saleSummary(User $actor, Sale $sale): array
    {
        $this->access->authorize($actor, 'sales.view', $sale->site_id);
        if ($sale->shift->operating_mode === 'STOCK_ONLY') {
            return ['payment_status' => 'UNKNOWN_PRE_CUTOVER', 'payment_status_at_checkout' => 'UNKNOWN_PRE_CUTOVER',
                'paid_at_checkout' => null, 'debt_added_at_checkout' => null, 'snapshot_id' => null, 'receipt_id' => null];
        }
        $this->runtime->assertFull();
        $this->access->authorize($actor, 'payments.view', $sale->site_id);
        $snapshot = SaleSettlementSnapshot::on($sale->getConnectionName())->where('sale_id', $sale->id)->first();
        if (! $snapshot || $snapshot->status !== 'POSTED' || $snapshot->site_id !== $sale->site_id
            || $snapshot->shift_id !== $sale->shift_id || $snapshot->business_period_id !== $sale->business_period_id
            || $snapshot->sale_kind !== $sale->sale_kind || $snapshot->customer_id !== $sale->customer_id
            || $snapshot->total_at_checkout !== $sale->total_amount) {
            throw new DomainError('SETTLEMENT_SNAPSHOT_MISSING', 'Đơn ca tiền thiếu bản chụp thanh toán hợp lệ; cần kiểm tra đối soát.');
        }
        $status = Money::of($snapshot->debt_added_at_checkout)->isZero() ? 'PAID'
            : (Money::of($snapshot->paid_at_checkout)->isZero() ? 'UNPAID' : 'PARTIALLY_PAID');

        return ['payment_status' => $status, 'payment_status_at_checkout' => $status,
            'snapshot_id' => $snapshot->id, 'receipt_id' => $snapshot->receipt_id,
            'paid_at_checkout' => $snapshot->paid_at_checkout, 'debt_added_at_checkout' => $snapshot->debt_added_at_checkout,
            'amount_tendered' => $snapshot->amount_tendered, 'change_amount' => $snapshot->change_amount,
            'retained_amount' => $snapshot->retained_amount, 'debt_collection_amount' => $snapshot->debt_collection_amount,
            'debt_before' => $snapshot->debt_before, 'debt_after' => $snapshot->debt_after];
    }

    public function account(User $actor, string $customerId, string $siteId): array
    {
        $this->runtime->assertFull();
        $this->access->authorize($actor, 'payments.view', $siteId);
        $account = CustomerSiteAccount::query()->where('customer_id', $customerId)->where('site_id', $siteId)->first();

        return ['account_id' => $account?->id, 'customer_id' => $customerId, 'site_id' => $siteId,
            'initialization_status' => $account->initialization_status ?? 'NOT_INITIALIZED',
            'balance' => $account?->initialization_status === 'READY' ? $account->balance : null,
            'version' => $account->version ?? 0, 'module_available' => true];
    }
}
