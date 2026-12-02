<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Actions;

use App\Models\User;
use App\Modules\Inventory\StockCountCommands;

final class BeginStockCount
{
    public function __construct(private StockCountCommands $commands) {}

    /** @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    public function handle(User $actor, string $requestKey, array $input): array
    {
        return $this->commands->begin($actor, $requestKey, $input);
    }
}
