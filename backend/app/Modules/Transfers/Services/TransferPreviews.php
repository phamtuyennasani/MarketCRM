<?php

declare(strict_types=1);

namespace App\Modules\Transfers\Services;

use App\Models\User;

final class TransferPreviews
{
    /** @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    public function handle(User $actor, string $id, array $input, string $kind): array
    {
        InterSiteTransferDisabled::deny();
    }
}
