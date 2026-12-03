<?php

declare(strict_types=1);

namespace App\Modules\Transfers\Actions;

use App\Models\User;
use App\Modules\Transfers\TransferCompensationCommands;

final class ConfirmTransferCompensation
{
    public const string OPERATION = 'transfers.compensation.confirm';

    public function __construct(private TransferCompensationCommands $commands) {}

    /**
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    public function handle(User $actor, string $transferId, string $compensationId, string $requestKey, array $input): array
    {
        return $this->commands->handle($actor, $transferId, $compensationId, $requestKey, $input, 'CONFIRM');
    }
}
