<?php

declare(strict_types=1);

namespace App\Modules\Payments\Contracts;

use App\Models\Shift;
use App\Models\User;
use App\Support\Commands\CommandContext;

interface SaleReturnFinancialBridge
{
    /** Called after Site, before Sale/stock locks. Null leaves the stock-only snapshot unchanged.
     * @return array<string,mixed>|null
     */
    public function prepare(User $actor, string $siteId, string $shiftId, string $saleId, string $kind,
        bool $lock = false, string $connection = 'mysql', ?int $expectedAccountVersion = null): ?array;

    /** @return array<string,mixed>|null */
    public function register(User $actor, Shift $shift, string $kind, string $sourceId, string $reason,
        CommandContext $command, ?string $recipientReference = null): ?array;

    /** @param array<string,mixed> $result */
    public function authorizeResult(User $actor, array $result, CommandContext $command): void;
}
