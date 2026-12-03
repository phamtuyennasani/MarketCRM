<?php

declare(strict_types=1);

namespace App\Modules\Payments\Refunds\Services;

use App\Modules\Payments\Refunds\Data\RefundLockIds;
use App\Modules\Payments\Refunds\Data\ReturnRegistrationFacts;
use App\Modules\Payments\Refunds\Data\ReturnResolutionSnapshot;
use App\Modules\Payments\Refunds\Queries\RefundRows;
use App\Modules\Payments\Refunds\Sources\ReturnFinancialSourceProof;
use App\Modules\Payments\Refunds\Sources\ReturnStockSourceProof;
use App\Modules\Payments\Refunds\Support\RefundGuard as Guard;
use App\Support\Commands\CommandContext;

/** Public internal state composes proven immutable approval with independently verified live payouts. */
final class ReturnFinancialState
{
    public function __construct(private RefundRows $rows, private ReturnStockSourceProof $stock, private ReturnPaymentBasis $basis,
        private ReturnFinancialSourceProof $proof, private RefundObligationState $obligations) {}

    public function registration(string $kind, string $sourceId, string $connection = 'mysql_report', bool $lock = false): ReturnRegistrationFacts
    {
        $this->unregistered($kind, $sourceId, $connection, $lock);

        return $this->basis->registration($this->stock->read($kind, $sourceId, $connection, $lock), $connection, $lock);
    }

    public function registrationWhilePosting(string $kind, string $sourceId, CommandContext $context, string $connection = 'mysql'): ReturnRegistrationFacts
    {
        $this->unregistered($kind, $sourceId, $connection, true);

        return $this->basis->registration($this->stock->read($kind, $sourceId, $connection, true,
            $this->rows->currentClaim($context, $connection)), $connection, true);
    }

    public function read(string $id, string $connection = 'mysql_report', bool $lock = false): ReturnResolutionSnapshot
    {
        return $this->compose($this->proof->read($id, $connection, $lock), $connection, $lock);
    }

    public function readApprovedCreationOnly(string $id, string $connection = 'mysql_report', bool $lock = false): ReturnResolutionSnapshot
    {
        $state = $this->proof->read($id, $connection, $lock);
        Guard::check(in_array($state->body['resolution']['status'], ['APPROVED_PENDING_PAYOUT', 'SETTLED'], true), 'RETURN_APPROVAL_REQUIRED');

        return $state;
    }

    public function assertPosting(string $id, CommandContext $context, string $connection = 'mysql'): ReturnResolutionSnapshot
    {
        return $this->compose($this->proof->read($id, $connection, true, $this->rows->currentClaim($context, $connection)),
            $connection, true, $context);
    }

    /** @param string $kind Server-validated RETURN or VOID */
    private function unregistered(string $kind, string $sourceId, string $connection, bool $lock): void
    {
        Guard::check(in_array($kind, ['RETURN', 'VOID'], true), 'REFUND_SOURCE_KIND');
        Guard::check($this->rows->read('return_financial_resolutions', $connection, ['source_kind' => $kind, 'source_id' => $sourceId], lock: $lock) === [],
            'RETURN_RESOLUTION_ALREADY_EXISTS');
    }

    private function compose(ReturnResolutionSnapshot $state, string $connection, bool $lock, ?CommandContext $context = null): ReturnResolutionSnapshot
    {
        $body = $state->body;
        $header = $body['resolution'];
        $ids = $state->lockIds;
        $currentBasis = $this->basis->read($header['sale_id'], $connection, $lock);
        $body['payment_basis'] = $currentBasis['payment_basis'];
        $body['account'] = $currentBasis['account'];
        $ids = RefundLockIds::merge($ids, $currentBasis['lock_ids']);
        $body['obligation'] = null;
        $body['financial_status'] = $header['status'];
        if ($header['refund_obligation_id'] !== null) {
            $obligation = $context === null ? $this->obligations->read($header['refund_obligation_id'], $connection, $lock)
                : $this->obligations->assertPosting($header['refund_obligation_id'], $context, $connection);
            $body['obligation'] = $obligation->body();
            $body['financial_status'] = $obligation->current['status'];
            $ids = RefundLockIds::merge($ids, $obligation->lockIds);
        }

        return new ReturnResolutionSnapshot($body, $ids);
    }
}
