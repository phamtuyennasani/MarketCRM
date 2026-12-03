<?php

declare(strict_types=1);

namespace App\Modules\Payments\CashClose\Actions;

use App\Models\User;
use App\Modules\Payments\CashClose\Data\CashFundMovementResult;
use App\Modules\Payments\CashClose\Data\ConfirmCashFundMovementData;
use App\Modules\Payments\CashClose\Services\CashFundMovementCommands;

final class ConfirmCashFundMovement
{
    public const string OPERATION = CashFundMovementResult::CONFIRM;

    public function __construct(private CashFundMovementCommands $commands) {}

    /** @param array<string,mixed> $input
     * @return array<string,mixed>
     */
    public function handle(User $actor, string $requestKey, array $input): array
    {
        $token = $input['preview_token'] ?? null;
        unset($input['preview_token']);

        return $this->commands->run($actor, $requestKey, ConfirmCashFundMovementData::from($input), $token);
    }
}
