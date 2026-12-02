<?php

declare(strict_types=1);

namespace App\Modules\Transfers;

use App\Models\Transfer;
use App\Models\User;
use App\Modules\Identity\Access;
use Illuminate\Auth\Access\AuthorizationException;

final class TransfersAccess
{
    public function __construct(private Access $access) {}

    public function viewSite(User $actor, string $siteId): void
    {
        $this->access->authorize($actor, 'transfers.view', $siteId);
    }

    public function view(User $actor, Transfer $transfer): void
    {
        if (! $this->access->allows($actor, 'transfers.view', $transfer->source_site_id)
            && ! $this->access->allows($actor, 'transfers.view', $transfer->destination_site_id)) {
            throw new AuthorizationException('Bạn không có quyền xem phiếu điều chuyển này.');
        }
    }

    public function allowsAt(User $actor, Transfer $transfer, string $permission, string $siteId): bool
    {
        return in_array($siteId, [$transfer->source_site_id, $transfer->destination_site_id], true)
            && $this->access->allows($actor, 'transfers.view', $siteId)
            && $this->access->allows($actor, $permission, $siteId);
    }
}
