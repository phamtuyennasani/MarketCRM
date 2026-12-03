<?php

declare(strict_types=1);

namespace App\Modules\Payments\CashClose\Data;

use LogicException;

/** Immutable operation-specific projections; no aggregate wallet facts. */
final class CashFundMovementResult
{
    public const string CREATE = 'cash.fund-movements.create';

    public const string CONFIRM = 'cash.fund-movements.confirm';

    public const string CANCEL = 'cash.fund-movements.cancel';

    /** @param array<string,mixed> $source
     * @return array<string,mixed>
     */
    public static function fromSourceFacts(array $source, string $operation): array
    {
        $status = match ($operation) {
            self::CREATE => 'PENDING_CONFIRMATION', self::CONFIRM => 'POSTED', self::CANCEL => 'CANCELLED',
            default => throw new LogicException('Unsupported cash movement operation.'),
        };

        return ['schema' => 1, 'operation' => $operation, 'document_id' => $source['id'], 'document_type' => 'CASH_FUND_MOVEMENT',
            'site_id' => $source['site_id'], 'code' => $source['code'], 'status' => $status, 'version' => $operation === self::CREATE ? 1 : 2,
            'amount' => $source['amount'], 'actual_amount' => $operation === self::CONFIRM ? $source['actual_amount'] : null,
            'cash_event_id' => $operation === self::CONFIRM ? $source['cash_event_id'] : null];
    }
}
