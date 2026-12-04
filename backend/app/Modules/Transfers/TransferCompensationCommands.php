<?php

declare(strict_types=1);

namespace App\Modules\Transfers;

use App\Models\User;
use App\Modules\Transfers\Services\InterSiteTransferDisabled;

final class TransferCompensationCommands
{
    /**
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    public function handle(User $actor, string $transferId, ?string $caseId, string $key, array $input, string $kind): array
    {
        InterSiteTransferDisabled::deny();
    }
}
