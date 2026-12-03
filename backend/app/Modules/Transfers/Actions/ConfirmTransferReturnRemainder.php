<?php

declare(strict_types=1);

namespace App\Modules\Transfers\Actions;

use App\Models\User;
use App\Modules\Transfers\TransferReturnCommands;

final class ConfirmTransferReturnRemainder
{
    public const string OPERATION = 'transfers.return.confirm-remainder';

    public function __construct(private TransferReturnCommands $commands) {}

    /**
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    public function handle(User $actor, string $transferId, string $resolutionId, string $requestKey, array $input): array
    {
        return $this->commands->handle($actor, $transferId, $resolutionId, $requestKey, $input, 'CONFIRM');
    }
}
