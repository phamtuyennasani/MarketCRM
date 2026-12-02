<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Actions;

use App\Models\User;
use App\Modules\Inventory\StockCountCommands;

final class ApproveStockCount
{
    public function __construct(private StockCountCommands $commands) {}

    /** @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    public function handle(User $actor, string $documentId, string $requestKey, array $input): array
    {
        return $this->commands->change($actor, $documentId, $requestKey, $input, 'approve');
    }
}
