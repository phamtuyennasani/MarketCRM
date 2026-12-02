<?php

declare(strict_types=1);

namespace App\Modules\Shifts\Actions;

use App\Models\User;
use App\Modules\Inventory\StockCountCommands;

final class CloseShift
{
    public function __construct(private StockCountCommands $commands) {}

    /** @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    public function handle(User $actor, string $shiftId, string $requestKey, array $input): array
    {
        return $this->commands->close($actor, $shiftId, $requestKey, $input);
    }
}
