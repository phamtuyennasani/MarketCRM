<?php

declare(strict_types=1);

namespace App\Modules\Payments\Refunds\Data;

use App\Modules\Payments\Corrections\Sources\CorrectionSourceProof;
use App\Modules\Payments\Refunds\Support\RefundGuard as Guard;
use App\Modules\Sales\Actions\ReceiveSaleReturn;
use App\Modules\Sales\Actions\VoidSale;
use App\Support\Commands\CommandContext;

/** Actual locked pending request in the owning CommandRunner transaction; never an HTTP proof flag. */
final readonly class CurrentRefundClaim
{
    /** @param array<string,mixed> $row */
    private function __construct(public array $row) {}

    /** @param array<string,mixed> $row */
    public static function fromRow(array $row, CommandContext $context): self
    {
        Guard::check(in_array($context->operation, [RefundCommandResult::REGISTER, RefundCommandResult::APPROVE,
            RefundCommandResult::CREATE_INTENT, RefundCommandResult::POST, RefundCommandResult::CANCEL,
            ReceiveSaleReturn::OPERATION, VoidSale::OPERATION, CorrectionSourceProof::APPROVE], true)
            && Guard::uuid($row['id'] ?? null) && ($row['operation'] ?? null) === $context->operation
            && ($row['request_key'] ?? null) === $context->requestKey && ($row['actor_user_id'] ?? null) === $context->actorUserId
            && ($row['site_id'] ?? null) === $context->siteId && Guard::uuid($context->siteId)
            && is_string($row['payload_hash'] ?? null) && preg_match('/\A[a-f0-9]{64}\z/D', $row['payload_hash']) === 1
            && array_diff(['posted_at', 'result_reference', 'result_payload'], array_keys($row)) === []
            && ($row['posted_at'] ?? null) === null && ($row['result_reference'] ?? null) === null && ($row['result_payload'] ?? null) === null,
            'REFUND_CURRENT_CLAIM');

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
