<?php

declare(strict_types=1);

namespace App\Modules\Payments;

use App\Models\Shift;
use App\Models\ShiftCloseSnapshot;
use App\Models\Site;
use App\Models\StockCount;
use App\Models\User;
use App\Modules\Payments\Contracts\ShiftCashLifecycle;
use App\Support\Commands\CommandContext;
use App\Support\Errors\DomainError;

final class StockOnlyCashLifecycle implements ShiftCashLifecycle
{
    public function lockShift(Site $site, string $shiftId, string $status): Shift
    {
        $shift = Shift::query()->whereKey($shiftId)->where('site_id', $site->id)->lockForUpdate()->first();
        if (! $shift || $shift->status !== $status) {
            throw new DomainError('SHIFT_CHANGED', 'Ca đã thay đổi hoặc không ở trạng thái phù hợp.');
        }
        if ($shift->operating_mode !== 'STOCK_ONLY') {
            throw new DomainError('SHIFT_CASH_CLOSE_REQUIRED', 'Ca có quỹ cần quy trình kiểm đếm và chốt quỹ.');
        }

        return $shift;
    }

    public function prepareBegin(User $actor, Shift $shift): ?array
    {
        return null;
    }

    public function begin(User $actor, Shift $shift, StockCount $stockCount, ?array $prepared, CommandContext $context, array $payload, array $result): array
    {
        return $result;
    }

    public function assertChange(User $actor, Shift $shift, StockCount $stockCount, string $verb): void {}

    public function cancelled(User $actor, Shift $shift, StockCount $stockCount, CommandContext $context, array $payload, array $result): void {}

    public function prepareClose(User $actor, Shift $shift, StockCount $stockCount, array $input, CommandContext $context): ?array
    {
        return null;
    }

    public function closed(User $actor, Shift $shift, StockCount $stockCount, ShiftCloseSnapshot $snapshot, ?array $prepared,
        CommandContext $context, array $payload, array $result): array
    {
        return $result;
    }
}
