<?php

declare(strict_types=1);

namespace Tests\Support\Legacy;

use App\Models\Sale;
use App\Models\User;
use App\Modules\Payments\Contracts\CheckoutContextProvider;
use App\Modules\Payments\Services\PaymentContext;
use App\Modules\Sales\Data\SaleData;
use App\Modules\Sales\SalesAccess;
use App\Support\Errors\DomainError;
use Illuminate\Validation\ValidationException;

final class LegacyCheckoutContextProvider implements CheckoutContextProvider
{
    public function __construct(private SalesAccess $reads) {}

    public function prepare(User $actor, SaleData $data, bool $lock = false, string $connection = 'mysql'): ?PaymentContext
    {
        if ($data->amountTendered !== null) {
            throw ValidationException::withMessages(['amount_tendered' => 'Schema kho chưa hỗ trợ thu tiền.']);
        }

        return null;
    }

    public function result(User $actor, Sale $sale): void
    {
        $this->reads->sale($actor, $sale);
        if ($sale->shift->operating_mode !== 'STOCK_ONLY') {
            throw new DomainError('PAYMENTS_MODULE_UNAVAILABLE', 'Schema kho không đọc kết quả thanh toán của ca tiền.');
        }
    }
}
