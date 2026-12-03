<?php

declare(strict_types=1);

namespace App\Modules\Payments;

use App\Models\Shift;
use App\Models\User;
use App\Modules\Payments\Contracts\ShiftCashOpening;
use App\Support\Commands\CommandContext;
use App\Support\Errors\DomainError;
use Illuminate\Validation\ValidationException;

final class StockOnlyShiftOpening implements ShiftCashOpening
{
    public function canonicalInput(User $actor, array $input): array
    {
        if (array_key_exists('opening', $input)) {
            throw ValidationException::withMessages(['opening' => 'Ca chỉ kho không nhận thông tin mở quỹ.']);
        }

        return $input;
    }

    public function opened(User $actor, Shift $shift, array $input, CommandContext $context): ?array
    {
        if ($shift->operating_mode !== 'STOCK_ONLY') {
            throw new DomainError('PAYMENTS_MODULE_UNAVAILABLE', 'Mở ca có quỹ yêu cầu cài đặt phần tài chính.', 409);
        }

        return null;
    }

    public function assertForMode(string $mode, array $input): void
    {
        if (array_key_exists('opening', $input)) {
            throw ValidationException::withMessages(['opening' => 'Ca chỉ kho không nhận thông tin mở quỹ.']);
        }
        if ($mode !== 'STOCK_ONLY') {
            throw new DomainError('PAYMENTS_MODULE_UNAVAILABLE', 'Mở ca có quỹ yêu cầu cài đặt phần tài chính.', 409);
        }
    }

    public function authorizeResult(User $actor, Shift $shift, array $result, CommandContext $context): void
    {
        if ($shift->operating_mode !== 'STOCK_ONLY' || array_key_exists('cash_session', $result)) {
            throw new DomainError('REQUEST_RESULT_NOT_FOUND', 'Kết quả mở ca không phù hợp với ca kho.', 404);
        }
    }
}
