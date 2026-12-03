<?php

declare(strict_types=1);

namespace App\Modules\Transfers\Services;

use App\Models\Transfer;
use App\Models\TransferCompensation;
use App\Models\User;
use App\Modules\Identity\Access;
use App\Modules\Transfers\TransfersAccess;
use App\Support\Errors\DomainError;
use Illuminate\Validation\ValidationException;

final class TransferCompensationPreparation
{
    public function __construct(private TransferLocks $locks, private TransfersAccess $reads, private Access $access) {}

    /** @return array{transfer: Transfer, case: TransferCompensation|null} */
    public function scope(User $actor, string $transferId, ?string $caseId, string $siteId, int $version, bool $lock = false, string $connection = 'mysql'): array
    {
        $scope = Transfer::on($connection)->whereKey($transferId)->firstOrFail();
        $this->reads->view($actor, $scope);
        if (! in_array($siteId, [$scope->source_site_id, $scope->destination_site_id], true)) {
            throw ValidationException::withMessages(['site_id' => 'Điểm thao tác phải là một trong hai đầu của phiếu.']);
        }
        $this->access->authorize($actor, 'transfers.view', $siteId);
        $this->access->authorize($actor, 'transfers.reconcile', $siteId);
        if ($lock) {
            $this->locks->sites([$scope->source_site_id, $scope->destination_site_id], true, $connection);
        }
        $transfer = Transfer::on($connection)->whereKey($transferId)->when($lock, fn ($query) => $query->lockForUpdate())->firstOrFail();
        $this->access->authorize($actor, 'transfers.view', $siteId);
        $this->access->authorize($actor, 'transfers.reconcile', $siteId);
        if ($transfer->dispatched_at === null || in_array($transfer->status, ['DRAFT', 'CANCELLED', 'POSTING'], true)) {
            throw new DomainError('TRANSFER_COMPENSATION_STATE_INVALID', 'Chỉ đối soát phiếu đã xuất.');
        }
        $case = $caseId === null ? null : TransferCompensation::on($connection)->whereKey($caseId)->where('transfer_id', $transferId)
            ->when($lock, fn ($query) => $query->lockForUpdate())->firstOrFail();
        if (($case->version ?? $transfer->version) !== $version) {
            throw new DomainError('TRANSFER_COMPENSATION_VERSION_CONFLICT', 'Hồ sơ đã thay đổi. Hãy đọc lại trước khi xác nhận.');
        }

        return ['transfer' => $transfer, 'case' => $case];
    }
}
