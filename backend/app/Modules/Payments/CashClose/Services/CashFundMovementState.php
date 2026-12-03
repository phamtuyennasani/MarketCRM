<?php

declare(strict_types=1);

namespace App\Modules\Payments\CashClose\Services;

use App\Modules\Payments\CashClose\Data\CashFundMovementResult;
use App\Modules\Payments\CashClose\Data\CashFundMovementSnapshot;
use App\Modules\Payments\CashClose\Sources\CashFundMovementSourceProof;
use App\Modules\Payments\CashClose\Sources\CashMovementClaimProof;
use App\Modules\Payments\Refunds\Queries\RefundRows;
use App\Modules\Payments\Refunds\Support\RefundGuard as Guard;
use App\Support\Commands\CommandContext;

final class CashFundMovementState
{
    public function __construct(private RefundRows $rows, private CashFundMovementSourceProof $proof, private CashMovementClaimProof $claims) {}

    public function read(string $id, string $connection = 'mysql_report', bool $lock = false): CashFundMovementSnapshot
    {
        $source = $this->rows->row('cash_fund_movements', $id, $connection, $lock);
        $this->proof->prove($source, $connection, $lock);

        return $this->snapshot($source);
    }

    public function assertPosting(string $id, CommandContext $context, string $connection = 'mysql'): CashFundMovementSnapshot
    {
        $current = $this->claims->current($context, $connection);
        $source = $this->rows->row('cash_fund_movements', $id, $connection, true);
        $field = $context->operation === CashFundMovementResult::CREATE ? 'create_request_result_id' : 'finalize_request_result_id';
        $status = match ($context->operation) {
            CashFundMovementResult::CREATE => 'PENDING_CONFIRMATION', CashFundMovementResult::CONFIRM => 'POSTED',
            CashFundMovementResult::CANCEL => 'CANCELLED', default => throw new \LogicException('Unexpected movement operation.'),
        };
        Guard::check($source[$field] === $current->row['id'] && $source['status'] === $status
            && $source['site_id'] === $current->row['site_id'], 'CASH_MOVEMENT_CURRENT_SOURCE');
        $this->proof->prove($source, $connection, true, $current);

        return $this->snapshot($source);
    }

    public function beforePosting(string $id, CommandContext $context, string $connection = 'mysql'): CashFundMovementSnapshot
    {
        $current = $this->claims->current($context, $connection);
        $source = $this->rows->row('cash_fund_movements', $id, $connection, true);

        return $this->snapshot($this->proof->beforePosting($source, $current, $connection));
    }

    /** @param array<string,mixed> $source */
    private function snapshot(array $source): CashFundMovementSnapshot
    {
        return new CashFundMovementSnapshot(['schema' => 1, 'movement' => $source],
            ['site_id' => $source['site_id'], 'cash_session_ids' => [$source['cash_session_id']]]);
    }
}
