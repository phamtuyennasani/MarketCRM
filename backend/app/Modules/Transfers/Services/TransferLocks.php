<?php

declare(strict_types=1);

namespace App\Modules\Transfers\Services;

use App\Models\Shift;
use App\Models\Site;
use App\Models\Transfer;
use App\Models\User;
use App\Modules\Identity\Access;
use App\Modules\Transfers\TransfersAccess;
use App\Support\Errors\DomainError;

final class TransferLocks
{
    public function __construct(private Access $access, private TransfersAccess $reads) {}

    /** Always acquire the entire set before a Shift/Transfer/stock lock.
     * @param  list<string>  $ids
     * @return array<string, Site>
     */
    public function sites(array $ids, bool $lock = false, string $connection = 'mysql'): array
    {
        $ids = array_values(array_unique($ids));
        sort($ids, SORT_STRING);
        $sites = [];
        foreach (Site::on($connection)->whereIn('id', $ids)->orderBy('id')->when($lock, fn ($query) => $query->lockForUpdate())->get() as $site) {
            $sites[$site->id] = $site;
        }
        if (count($sites) !== count($ids)) {
            throw new DomainError('TRANSFER_SITE_NOT_FOUND', 'Không tìm thấy đủ hai điểm của điều chuyển.');
        }

        return $sites;
    }

    /** @return array{transfer: Transfer, shift: Shift, sites: array<string, Site>} */
    public function current(User $actor, string $id, string $actingSiteId, string $permission, string $shiftId, int $version,
        bool $lock = false, string $connection = 'mysql'): array
    {
        $scope = Transfer::on($connection)->whereKey($id)->firstOrFail();
        $this->reads->view($actor, $scope);
        if (! in_array($actingSiteId, [$scope->source_site_id, $scope->destination_site_id], true)) {
            throw new DomainError('TRANSFER_RESPONSIBILITY_SITE_INVALID', 'Điểm thao tác phải là một trong hai đầu của phiếu.');
        }
        $this->reads->viewSite($actor, $actingSiteId);
        $this->access->authorize($actor, $permission, $actingSiteId);
        $sites = $this->sites([$scope->source_site_id, $scope->destination_site_id], $lock, $connection);
        $site = $sites[$actingSiteId];
        if (! $site->is_active || $site->opening_status !== 'READY_TO_OPERATE') {
            throw new DomainError('STOCK_SITE_NOT_READY', 'Điểm thao tác chưa sẵn sàng ghi nhận kho.');
        }
        $shift = Shift::on($connection)->whereKey($shiftId)->where('site_id', $actingSiteId)
            ->when($lock, fn ($query) => $query->lockForUpdate())->first();
        if (! $shift || $shift->status !== 'OPEN') {
            throw new DomainError(match ($shift?->status) {
                'COUNTING' => 'SHIFT_COUNTING', 'CLOSED' => 'SHIFT_CLOSED', default => 'SHIFT_NOT_OPEN',
            }, 'Ca của điểm thao tác phải đang mở. Hãy đọc lại ca trước khi xác nhận.');
        }
        if (! in_array($shift->operating_mode, ['STOCK_ONLY', 'STOCK_AND_CASH'], true)) {
            throw new DomainError('OPERATING_MODE_UNSUPPORTED', 'Chế độ ca không hỗ trợ nghiệp vụ điều chuyển kho.');
        }
        $transfer = Transfer::on($connection)->whereKey($id)->when($lock, fn ($query) => $query->lockForUpdate())->firstOrFail();
        // A draft may have changed destination while we waited on its source
        // Site. Never acquire the replacement Site out of order; roll back.
        if ($transfer->source_site_id !== $scope->source_site_id || $transfer->destination_site_id !== $scope->destination_site_id) {
            throw new DomainError('TRANSFER_CHANGED', 'Hai đầu của phiếu đã thay đổi. Hãy đọc lại nguồn.');
        }
        // Permission/assignment can be revoked while this command waits for
        // a Site. Inspection and observation-only receipts have no stock
        // resolver that could perform a later write-authorization check.
        $this->reads->viewSite($actor, $actingSiteId);
        $this->access->authorize($actor, $permission, $actingSiteId);
        if ($transfer->version !== $version) {
            throw new DomainError('TRANSFER_VERSION_CONFLICT', 'Phiếu đã có thao tác mới. Hãy đọc lại trước khi xác nhận.');
        }

        return ['transfer' => $transfer, 'shift' => $shift, 'sites' => $sites];
    }
}
