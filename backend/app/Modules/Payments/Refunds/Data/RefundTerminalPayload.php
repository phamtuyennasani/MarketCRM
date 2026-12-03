<?php

declare(strict_types=1);

namespace App\Modules\Payments\Refunds\Data;

use LogicException;

/** A terminal intent may be retried with a new transport key, never a new cash event. */
final class RefundTerminalPayload
{
    /** @param array<string,mixed> $source
     * @return array<string,mixed>
     */
    public static function fromSourceFacts(array $source, string $operation): array
    {
        return match ($operation) {
            RefundCommandResult::POST => PayoutConfirmationData::from([
                'schema' => 1, 'obligation_id' => $source['obligation_id'], 'payout_intent_id' => $source['payout_intent_id'],
                'expected_version' => 1, 'amount' => $source['amount'], 'method' => 'CASH',
                'delivery_reference' => $source['delivery_reference'], 'confirmed_delivered' => true,
                'remainder_not_delivered' => $source['remainder_not_delivered'], 'remainder_reason' => $source['remainder_reason'],
            ])->payload(),
            RefundCommandResult::CANCEL => PayoutCancellationData::from([
                'schema' => 1, 'payout_intent_id' => $source['id'], 'expected_version' => 1,
                'confirmed_not_delivered' => true, 'reason' => $source['finalization_reason'],
            ])->payload(),
            default => throw new LogicException('Only POST/CANCEL have a terminal refund payload.'),
        };
    }
}
