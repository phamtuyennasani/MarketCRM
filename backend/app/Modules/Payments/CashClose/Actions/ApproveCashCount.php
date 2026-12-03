<?php

declare(strict_types=1);

namespace App\Modules\Payments\CashClose\Actions;

use App\Models\User;
use App\Modules\Payments\CashClose\Services\CashCountCommands;

final class ApproveCashCount
{
    public function __construct(private CashCountCommands $commands) {}

    /** @param array<string,mixed> $input
     * @return array<string,mixed>
     */
    public function handle(User $actor, string $key, array $input): array
    {
        return $this->commands->handle($actor, $key, $input, 'approve');
    }
}
