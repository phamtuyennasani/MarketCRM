<?php

declare(strict_types=1);

namespace App\Modules\Payments\Contracts;

use App\Models\Shift;
use App\Models\ShiftCloseSnapshot;
use App\Models\Site;
use App\Models\StockCount;
use App\Models\User;
use App\Support\Commands\CommandContext;

/** All calls occur inside the existing stock command's outer transaction. */
interface ShiftCashLifecycle
{
    public function lockShift(Site $site, string $shiftId, string $status): Shift;

    /** @return array<string,mixed>|null */
    public function prepareBegin(User $actor, Shift $shift): ?array;

    /** @param array<string,mixed>|null $prepared
     * @param  array<string,mixed>  $payload
     * @param  array<string,mixed>  $result
     * @return array<string,mixed>
     */
    public function begin(User $actor, Shift $shift, StockCount $stockCount, ?array $prepared, CommandContext $context, array $payload, array $result): array;

    public function assertChange(User $actor, Shift $shift, StockCount $stockCount, string $verb): void;

    /** @param array<string,mixed> $payload
     * @param  array<string,mixed>  $result
     */
    public function cancelled(User $actor, Shift $shift, StockCount $stockCount, CommandContext $context, array $payload, array $result): void;

    /** @param array<string,mixed> $input
     * @return array<string,mixed>|null
     */
    public function prepareClose(User $actor, Shift $shift, StockCount $stockCount, array $input, CommandContext $context): ?array;

    /** @param array<string,mixed>|null $prepared
     * @param  array<string,mixed>  $payload
     * @param  array<string,mixed>  $result
     * @return array<string,mixed>
     */
    public function closed(User $actor, Shift $shift, StockCount $stockCount, ShiftCloseSnapshot $snapshot, ?array $prepared,
        CommandContext $context, array $payload, array $result): array;
}
