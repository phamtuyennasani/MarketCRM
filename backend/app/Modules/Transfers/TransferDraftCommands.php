<?php

declare(strict_types=1);

namespace App\Modules\Transfers;

use App\Models\User;
use App\Modules\Transfers\Services\InterSiteTransferDisabled;

final class TransferDraftCommands
{
    /** @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    public function save(User $actor, string $key, array $input, ?string $id = null): array
    {
        InterSiteTransferDisabled::deny();
    }

    /** @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    public function cancel(User $actor, string $id, string $key, array $input): array
    {
        InterSiteTransferDisabled::deny();
    }
}
