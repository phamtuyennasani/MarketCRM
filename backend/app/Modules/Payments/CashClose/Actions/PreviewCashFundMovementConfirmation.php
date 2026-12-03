<?php

declare(strict_types=1);

namespace App\Modules\Payments\CashClose\Actions;

use App\Models\User;
use App\Modules\Payments\CashClose\Data\CashFundMovementResult;
use App\Modules\Payments\CashClose\Data\ConfirmCashFundMovementData;
use App\Modules\Payments\CashClose\Services\CashFundMovementCommands;

final class PreviewCashFundMovementConfirmation
{
    public const string OPERATION = CashFundMovementResult::CONFIRM;

    public function __construct(private CashFundMovementCommands $commands) {}

    /** @param array<string,mixed> $input
     * @return array<string,mixed>
     */
    public function handle(User $actor, array $input): array
    {
        return $this->commands->preview($actor, ConfirmCashFundMovementData::from($input));
    }
}
