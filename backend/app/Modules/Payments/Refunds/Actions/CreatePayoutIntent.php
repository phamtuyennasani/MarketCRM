<?php

declare(strict_types=1);

namespace App\Modules\Payments\Refunds\Actions;

use App\Models\User;
use App\Modules\Payments\Refunds\Data\PayoutIntentData;
use App\Modules\Payments\Refunds\Data\RefundCommandResult;
use App\Modules\Payments\Refunds\Services\RefundPayoutCommands;

final class CreatePayoutIntent
{
    public const string OPERATION = RefundCommandResult::CREATE_INTENT;

    public function __construct(private RefundPayoutCommands $commands) {}

    /** @param array<string,mixed> $input
     * @return array<string,mixed>
     */
    public function handle(User $actor, string $requestKey, array $input): array
    {
        $token = $input['preview_token'] ?? null;
        unset($input['preview_token']);

        return $this->commands->run($actor, $requestKey, PayoutIntentData::from($input), $token);
    }
}
