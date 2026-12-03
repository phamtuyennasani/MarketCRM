<?php

namespace App\Modules\Payments;

use App\Models\Sale;
use App\Models\User;
use App\Modules\Payments\Contracts\PaymentInformation;

final class NullPaymentInformation implements PaymentInformation
{
    public function saleStatus(Sale $sale): string
    {
        return 'UNKNOWN_PRE_CUTOVER';
    }

    public function account(User $actor, string $customerId, string $siteId): array
    {
        return ['customer_id' => $customerId, 'site_id' => $siteId, 'initialization_status' => 'NOT_INITIALIZED', 'balance' => null, 'payment_status' => 'UNKNOWN_PRE_CUTOVER', 'module_available' => false];
    }
}
