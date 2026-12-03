<?php

declare(strict_types=1);

namespace App\Modules\Payments\Refunds\Actions;

use App\Models\User;
use App\Modules\Payments\Refunds\Data\PayoutConfirmationData;
use App\Modules\Payments\Refunds\Data\RefundCommandResult;
use App\Modules\Payments\Refunds\Services\RefundPayoutCommands;

final class PostRefundPayout
{
    public const string OPERATION = RefundCommandResult::POST;

    public function __construct(private RefundPayoutCommands $commands) {}

    /** @param array<string,mixed> $input
     * @return array<string,mixed>
     */
    public function handle(User $actor, string $requestKey, array $input): array
    {
        return $this->commands->run($actor, $requestKey, PayoutConfirmationData::from($input));
    }
}
