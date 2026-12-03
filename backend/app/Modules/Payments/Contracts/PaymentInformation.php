<?php

namespace App\Modules\Payments\Contracts;

use App\Models\Sale;
use App\Models\User;

interface PaymentInformation
{
    public function saleStatus(Sale $sale): string;

    /** @return array<string,mixed> */
    public function account(User $actor, string $customerId, string $siteId): array;
}
