<?php

declare(strict_types=1);

namespace App\Modules\Payments\Refunds\Services;

use App\Modules\Payments\Corrections\Services\ReceiptCreationState;
use App\Modules\Payments\Refunds\Data\RefundLockIds;
use App\Modules\Payments\Refunds\Data\ReturnApprovalData;
use App\Modules\Payments\Refunds\Data\ReturnResolutionSnapshot;
use App\Modules\Payments\Refunds\Queries\RefundRows;
use App\Modules\Payments\Refunds\Support\RefundGuard as Guard;

/** Typed receipt evidence. It proves ownership/history; it never allocates a collection to a sale. */
final class ReturnApprovalEvidence
{
    public function __construct(private ReceiptCreationState $receipts, private RefundRows $rows) {}

    /** @return list<array<string,mixed>> */
    public function read(ReturnResolutionSnapshot $snapshot, ReturnApprovalData $approval, string $connection = 'mysql_report', bool $lock = false): array
    {
        $sale = $snapshot->body['sale'];
        $result = [];
        foreach ($approval->values['evidence_receipt_ids'] as $id) {
            $scope = $this->rows->connection($connection)->table('payment_receipts')->select(['id', 'site_id', 'customer_id', 'sale_id'])->where('id', $id)->first();
            Guard::check($scope !== null && $scope->site_id === $sale['site_id'] && $scope->customer_id === $sale['customer_id']
                && ($sale['customer_id'] !== null || $scope->sale_id === $sale['id']), 'RETURN_EVIDENCE_RECEIPT_SCOPE');
            $receipt = $this->receipts->read($id, $connection, $lock);
            $body = $receipt->body;
            Guard::check($body['site_id'] === $sale['site_id'] && $body['original_customer_id'] === $sale['customer_id']
                && ($sale['customer_id'] !== null || $body['sale_id'] === $sale['id']), 'RETURN_EVIDENCE_RECEIPT_SCOPE');
            $result[] = $receipt->manifest();
        }

        return $result;
    }

    /** @return array<string,mixed> */
    public function discovery(ReturnResolutionSnapshot $snapshot, ReturnApprovalData $approval, string $connection = 'mysql_report'): array
    {
        $this->read($snapshot, $approval, $connection);
        $sets = [['site_id' => $snapshot->body['resolution']['site_id']]];
        foreach ($approval->values['evidence_receipt_ids'] as $id) {
            $sets[] = $this->receipts->lockIds($id, $connection);
        }

        return RefundLockIds::merge(...$sets);
    }

    /** Re-prove the recorded immutable revisions without replacing them with later receipt money.
     * @param  array<array-key,mixed>  $captured  Decoded persisted evidence, validated below before use.
     * @return list<array<string,mixed>>
     */
    public function captured(ReturnResolutionSnapshot $snapshot, ReturnApprovalData $approval, array $captured, string $connection = 'mysql_report', bool $lock = false): array
    {
        Guard::check(array_is_list($captured) && array_column($captured, 'receipt_id') === $approval->values['evidence_receipt_ids'], 'RETURN_EVIDENCE_HISTORY');
        $sale = $snapshot->body['sale'];
        $result = [];
        foreach ($captured as $manifest) {
            Guard::check(is_array($manifest) && Guard::uuid($manifest['receipt_id'] ?? null) && is_int($manifest['source_version'] ?? null), 'RETURN_EVIDENCE_HISTORY');
            $receipt = $this->receipts->read($manifest['receipt_id'], $connection, $lock, $manifest['source_version']);
            $body = $receipt->body;
            Guard::check($body['site_id'] === $sale['site_id'] && $body['original_customer_id'] === $sale['customer_id']
                && ($sale['customer_id'] !== null || $body['sale_id'] === $sale['id']) && Guard::same($receipt->manifest(), $manifest), 'RETURN_EVIDENCE_HISTORY');
            $result[] = $receipt->manifest();
        }

        return $result;
    }
}
