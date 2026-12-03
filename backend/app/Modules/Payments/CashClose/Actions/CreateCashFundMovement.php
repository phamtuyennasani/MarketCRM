<?php

declare(strict_types=1);

namespace App\Modules\Payments\CashClose\Actions;

use App\Models\User;
use App\Modules\Payments\CashClose\Data\CashFundMovementResult;
use App\Modules\Payments\CashClose\Data\CreateCashFundMovementData;
use App\Modules\Payments\CashClose\Services\CashFundMovementCommands;

final class CreateCashFundMovement
{
    public const string OPERATION = CashFundMovementResult::CREATE;

    public function __construct(private CashFundMovementCommands $commands) {}

    /** @param array<string,mixed> $input
     * @return array<string,mixed>
     */
    public function handle(User $actor, string $requestKey, array $input): array
    {
        $token = $input['preview_token'] ?? null;
        unset($input['preview_token']);

        return $this->commands->run($actor, $requestKey, CreateCashFundMovementData::from($input), $token);
    }
}
