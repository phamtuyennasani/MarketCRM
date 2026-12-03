<?php

declare(strict_types=1);

namespace App\Modules\Payments\CashClose\Data;

use App\Modules\Payments\Refunds\Support\RefundGuard as Guard;
use App\Support\Commands\CommandContext;

/** Server-only exact pending command. Ordinary readers cannot supply an exemption flag. */
final readonly class CurrentCashMovementClaim
{
    /** @param array<string,mixed> $row */
    private function __construct(public array $row) {}

    /** @param array<string,mixed> $row */
    public static function fromRow(array $row, CommandContext $context): self
    {
        Guard::check(in_array($context->operation, [CashFundMovementResult::CREATE, CashFundMovementResult::CONFIRM, CashFundMovementResult::CANCEL], true)
            && Guard::uuid($row['id'] ?? null) && ($row['operation'] ?? null) === $context->operation
            && ($row['request_key'] ?? null) === $context->requestKey && ($row['actor_user_id'] ?? null) === $context->actorUserId
            && ($row['site_id'] ?? null) === $context->siteId && Guard::uuid($context->siteId)
            && is_string($row['payload_hash'] ?? null) && preg_match('/\A[a-f0-9]{64}\z/D', $row['payload_hash']) === 1
            && array_diff(['posted_at', 'result_reference', 'result_payload'], array_keys($row)) === []
            && $row['posted_at'] === null && $row['result_reference'] === null && $row['result_payload'] === null,
            'CASH_MOVEMENT_CURRENT_CLAIM');

        return new self($row);
    }

    /** @param array<string,mixed> $request
     * @param  array<string,mixed>  $source
     */
    public function permits(array $request, array $source, string $field, string $operation, string $actor): bool
    {
        return $request === $this->row && ($source[$field] ?? null) === $this->row['id'] && $operation === $this->row['operation']
            && $actor === $this->row['actor_user_id'] && ($source['site_id'] ?? null) === $this->row['site_id'];
    }
}
