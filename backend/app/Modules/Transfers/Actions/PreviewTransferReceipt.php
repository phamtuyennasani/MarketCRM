<?php

declare(strict_types=1);

namespace App\Modules\Transfers\Actions;

use App\Models\User;
use App\Modules\Transfers\Services\TransferPreviews;

final class PreviewTransferReceipt
{
    public function __construct(private TransferPreviews $previews) {}

    /** @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    public function handle(User $actor, string $transferId, array $input): array
    {
        return $this->previews->handle($actor, $transferId, $input, 'RECEIPT');
    }
}
