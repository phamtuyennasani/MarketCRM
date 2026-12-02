<?php

declare(strict_types=1);

namespace App\Modules\Transfers\Actions;

use App\Models\User;
use App\Modules\Transfers\TransferDraftCommands;

final class CancelTransfer
{
    public const OPERATION = 'transfers.cancel';

    public function __construct(private TransferDraftCommands $commands) {}

    /** @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    public function handle(User $actor, string $transferId, string $requestKey, array $input): array
    {
        return $this->commands->cancel($actor, $transferId, $requestKey, $input);
    }
}
