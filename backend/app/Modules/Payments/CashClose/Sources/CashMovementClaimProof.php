<?php

declare(strict_types=1);

namespace App\Modules\Payments\CashClose\Sources;

use App\Modules\Payments\CashClose\Data\CashFundMovementResult;
use App\Modules\Payments\CashClose\Data\CurrentCashMovementClaim;
use App\Modules\Payments\Refunds\Queries\RefundRows;
use App\Modules\Payments\Refunds\Sources\RefundClaimProof;
use App\Modules\Payments\Refunds\Support\RefundGuard as Guard;
use App\Support\Commands\CommandContext;

final class CashMovementClaimProof
{
    public function __construct(private RefundRows $rows) {}

    public function current(CommandContext $context, string $connection): CurrentCashMovementClaim
    {
        $requests = $this->rows->read('request_results', $connection, ['operation' => $context->operation, 'request_key' => $context->requestKey], lock: true);
        Guard::check(count($requests) === 1, 'CASH_MOVEMENT_CURRENT_CLAIM');

        return CurrentCashMovementClaim::fromRow($requests[0], $context);
    }

    /** @param array<string,mixed> $source
     * @param  array<string,mixed>  $payload
     */
    public function prove(array $source, string $field, string $operation, string $actor, array $payload,
        string $connection, bool $lock, ?CurrentCashMovementClaim $current = null): void
    {
        $request = $this->rows->row('request_results', $source[$field], $connection, $lock);
        Guard::check($request['site_id'] === $source['site_id'] && $request['actor_user_id'] === $actor
            && $request['operation'] === $operation && $request['payload_hash'] === RefundClaimProof::payloadHash($source['site_id'], $payload), 'CASH_MOVEMENT_COMMAND_PROOF');
        if ($current?->permits($request, $source, $field, $operation, $actor)) {
            return;
        }
        Guard::utc($request['posted_at']);
        Guard::check($request['result_reference'] === $source['id'] && is_array($request['result_payload'])
            && Guard::same($request['result_payload'], CashFundMovementResult::fromSourceFacts($source, $operation)), 'CASH_MOVEMENT_COMMAND_PROOF');
    }
}
