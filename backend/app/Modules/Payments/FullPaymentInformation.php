<?php

namespace App\Modules\Payments;

use App\Models\CustomerSiteAccount;
use App\Models\Sale;
use App\Models\User;
use App\Modules\Identity\Access;
use App\Modules\Payments\Contracts\PaymentInformation;

final class FullPaymentInformation implements PaymentInformation
{
    public function __construct(private PaymentRuntime $runtime, private Access $access) {}

    public function saleStatus(Sale $sale): string
    {
        // B13 has no settlement snapshots; old STOCK_ONLY sales are never backfilled.
        return 'UNKNOWN_PRE_CUTOVER';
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
