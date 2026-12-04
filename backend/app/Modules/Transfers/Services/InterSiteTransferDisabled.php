<?php

declare(strict_types=1);

namespace App\Modules\Transfers\Services;

use App\Support\Errors\DomainError;

final class InterSiteTransferDisabled
{
    public const string CODE = 'INTER_SITE_TRANSFER_DISABLED';

    public const string MESSAGE = 'Điều chuyển hàng giữa các sạp đã ngừng áp dụng. Mỗi sạp quản lý nhập, tồn và bán độc lập.';

    public static function deny(): never
    {
        throw new DomainError(self::CODE, self::MESSAGE, 410);
    }
}
