<?php

declare(strict_types=1);

namespace App\Modules\Transfers\Actions;

use App\Models\User;
use App\Modules\Transfers\TransferPostingCommands;

final class RecordTransitWaste
{
    public const OPERATION = 'transfers.transit-waste.post';

    public function __construct(private TransferPostingCommands $commands) {}

    /** @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    public function handle(User $actor, string $transferId, string $requestKey, array $input): array
    {
        return $this->commands->handle($actor, $transferId, $requestKey, $input, 'WASTE');
    }
}
