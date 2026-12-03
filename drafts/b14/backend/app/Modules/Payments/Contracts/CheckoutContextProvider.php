<?php

declare(strict_types=1);

namespace App\Modules\Payments\Contracts;

use App\Models\Sale;
use App\Models\User;
use App\Modules\Payments\Services\PaymentContext;
use App\Modules\Sales\Data\SaleData;

interface CheckoutContextProvider
{
    public function prepare(User $actor, SaleData $data, bool $lock = false, string $connection = 'mysql'): ?PaymentContext;

    public function result(User $actor, Sale $sale): void;
}
