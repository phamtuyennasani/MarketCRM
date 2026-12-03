<?php

namespace App\Modules\Payments\Contracts;

use App\Models\Sale;
use App\Models\User;

interface PaymentInformation
{
    public function saleStatus(Sale $sale, ?User $actor = null): string;

    /** Original checkout facts; current receivable balance is a separate read.
     * @return array<string,mixed>
     */
    public function saleSummary(User $actor, Sale $sale): array;

    /** @return array<string,mixed> */
    public function account(User $actor, string $customerId, string $siteId): array;
}
