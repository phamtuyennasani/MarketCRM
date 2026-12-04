<?php

declare(strict_types=1);

namespace App\Modules\Transfers\Actions;

use App\Models\User;
use App\Modules\Transfers\Services\InterSiteTransferDisabled;

final class PreviewTransferCompensation
{
    /**
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    public function handle(User $actor, string $transferId, string $caseId, array $input): array
    {
        InterSiteTransferDisabled::deny();
    }
}
