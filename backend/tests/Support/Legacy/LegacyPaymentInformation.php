<?php

namespace Tests\Support\Legacy;

use App\Models\Sale;
use App\Models\User;
use App\Modules\Payments\Contracts\PaymentInformation;
use App\Support\Errors\DomainError;

final class LegacyPaymentInformation implements PaymentInformation
{
    public function saleStatus(Sale $sale, ?User $actor = null): string
    {
        return 'UNKNOWN_PRE_CUTOVER';
    }

    public function saleSummary(User $actor, Sale $sale): array
    {
        if ($sale->shift->operating_mode !== 'STOCK_ONLY') {
            throw new DomainError('PAYMENTS_MODULE_UNAVAILABLE', 'Schema kho chưa đọc được thanh toán của ca tiền.');
        }

        return ['payment_status' => 'UNKNOWN_PRE_CUTOVER', 'payment_status_at_checkout' => 'UNKNOWN_PRE_CUTOVER',
            'paid_at_checkout' => null, 'debt_added_at_checkout' => null, 'snapshot_id' => null, 'receipt_id' => null];
    }

    public function account(User $actor, string $customerId, string $siteId): array
    {
        return ['customer_id' => $customerId, 'site_id' => $siteId, 'initialization_status' => 'NOT_INITIALIZED', 'balance' => null, 'payment_status' => 'UNKNOWN_PRE_CUTOVER', 'module_available' => false];
    }
}
