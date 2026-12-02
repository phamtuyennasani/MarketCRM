<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Services;

use App\Models\Lot;
use App\Models\Shift;
use App\Models\Site;
use App\Models\StockBalance;
use App\Models\StockLocation;
use App\Models\User;
use App\Modules\Identity\Access;
use App\Support\Errors\DomainError;
use Illuminate\Validation\ValidationException;

final class StockMutationLocks
{
    public function __construct(private Access $access) {}

    public function scope(User $actor, string $permission, string $siteId, string $shiftId): Shift
    {
        $this->access->authorize($actor, $permission, $siteId);
        $site = Site::query()->whereKey($siteId)->lockForUpdate()->firstOrFail();
        if (! $site->is_active || $site->opening_status !== 'READY_TO_OPERATE') {
            throw new DomainError('STOCK_SITE_NOT_READY', 'Điểm bán chưa sẵn sàng ghi nhận kho.');
        }
        $shift = Shift::query()->whereKey($shiftId)->where('site_id', $siteId)->lockForUpdate()->first();
        if (! $shift || $shift->status !== 'OPEN') {
            throw new DomainError('SHIFT_CHANGED', 'Ca đã thay đổi hoặc đang kiểm kê. Hãy đọc lại ca trước khi xác nhận.');
        }

        return $shift;
    }

    /**
     * @param  list<string>  $lotIds
     * @param  list<string>  $conditions
     * @return array{location:StockLocation,lots:array<string,Lot>,qty:array<string,string>}
     */
    public function stock(Shift $shift, array $lotIds, array $conditions): array
    {
        $location = StockLocation::query()->firstOrCreate(['site_id' => $shift->site_id], ['type' => 'SITE']);
        $location = StockLocation::query()->whereKey($location->id)->lockForUpdate()->firstOrFail();
        $ids = array_values(array_unique($lotIds));
        sort($ids, SORT_STRING);
        $lots = [];
        foreach (Lot::query()->whereIn('id', $ids)->orderBy('id')->lockForUpdate()->get() as $lot) {
            $lots[$lot->id] = $lot;
        }
        if (count($lots) !== count($ids)) {
            throw ValidationException::withMessages(['lines' => 'Có lô không tồn tại. Không tự tạo lô chưa xác minh.']);
        }
        $keys = [];
        foreach ($ids as $id) {
            foreach (array_unique($conditions) as $condition) {
                $keys[$id.'|'.$condition] = [$id, $condition];
            }
        }
        ksort($keys, SORT_STRING);
        $quantities = [];
        foreach ($keys as $key => [$lotId, $condition]) {
            $balance = StockBalance::query()->where('location_id', $location->id)->where('lot_id', $lotId)->where('condition', $condition)->lockForUpdate()->first();
            $quantities[$key] = $balance->qty ?? '0.000';
        }

        return ['location' => $location, 'lots' => $lots, 'qty' => $quantities];
    }
}
