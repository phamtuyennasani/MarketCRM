<?php

declare(strict_types=1);

namespace App\Modules\Payments\CashClose\Support;

use App\Support\Errors\DomainError;

final class CashCloseGuard
{
    public static function check(bool $condition, string $code = 'CASH_CLOSE_SOURCE_INCONSISTENT'): void
    {
        if (! $condition) {
            throw new DomainError($code, 'Kiểm đếm hoặc bàn giao tiền không khớp chứng từ nguồn. Cần đối soát trước khi tiếp tục.', 409);
        }
    }
}
