<?php

declare(strict_types=1);

namespace App\Modules\Payments\Refunds\Sources;

use App\Modules\Payments\Refunds\Data\CurrentRefundClaim;
use App\Modules\Payments\Refunds\Support\RefundGuard as Guard;
use App\Support\Commands\CanonicalPayload;

/** Complete operation-specific expected result and normalized payload hash come from typed source proof. */
final class RefundClaimProof
{
    /** @param array<string,mixed> $payload */
    public static function payloadHash(string $siteId, array $payload): string
    {
        return (new CanonicalPayload)->hash(['site_id' => $siteId, 'payload' => $payload]);
    }

    /** @param array<string,mixed> $source
     * @param  array<string,array<string,mixed>>  $requests
     * @param  array<string,mixed>  $expectedResult
     */
    public function claim(array $source, array $requests, string $field, string $operation, string $actor,
        string $reference, array $expectedResult, string $expectedPayloadHash, ?CurrentRefundClaim $current = null): void
    {
        Guard::check(Guard::uuid($source[$field] ?? null) && preg_match('/\A[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}\z/D', $actor) === 1
            && preg_match('/\A[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}\z/D', $reference) === 1
            && preg_match('/\A[a-f0-9]{64}\z/D', $expectedPayloadHash) === 1, 'REFUND_COMMAND_PROOF');
        $request = $requests[$source[$field]] ?? null;
        Guard::check($request !== null && ($request['id'] ?? null) === $source[$field]
            && ($request['site_id'] ?? null) === ($source['site_id'] ?? null) && ($request['actor_user_id'] ?? null) === $actor
            && ($request['operation'] ?? null) === $operation && ($request['payload_hash'] ?? null) === $expectedPayloadHash,
            'REFUND_COMMAND_PROOF');
        if ($current?->permits($request, $source, $field, $operation, $actor)) {
            return;
        }
        Guard::check(($request['posted_at'] ?? null) !== null && ($request['result_reference'] ?? null) === $reference
            && is_array($request['result_payload'] ?? null), 'REFUND_COMMAND_PROOF');
        Guard::utc($request['posted_at']);
        Guard::check(Guard::same($request['result_payload'], $expectedResult), 'REFUND_COMMAND_PROOF');
    }
}
