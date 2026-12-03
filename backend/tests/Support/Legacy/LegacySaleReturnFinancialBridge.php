<?php

declare(strict_types=1);

namespace Tests\Support\Legacy;

use App\Models\Shift;
use App\Models\User;
use App\Modules\Payments\Contracts\SaleReturnFinancialBridge;
use App\Support\Commands\CommandContext;

final class LegacySaleReturnFinancialBridge implements SaleReturnFinancialBridge
{
    public function prepare(User $actor, string $siteId, string $shiftId, string $saleId, string $kind,
        bool $lock = false, string $connection = 'mysql'): ?array
    {
        return null;
    }

    public function register(User $actor, Shift $shift, string $kind, string $sourceId, string $reason, CommandContext $command): ?string
    {
        return null;
    }

    public function authorizeResult(User $actor, array $result, CommandContext $command): void {}
}
