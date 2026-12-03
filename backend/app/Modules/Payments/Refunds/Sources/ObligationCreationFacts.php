<?php

declare(strict_types=1);

namespace App\Modules\Payments\Refunds\Sources;

use App\Modules\Payments\Refunds\Support\RefundGuard as Guard;

/** Canonical immutable creation projection only. Normal state readers must also prove live progression. */
final class ObligationCreationFacts
{
    public const array HISTORICAL_FIELDS = ['id', 'source_type', 'source_id', 'correction_refund_source_id', 'site_id', 'sale_id',
        'receipt_kind', 'customer_id', 'recipient_reference', 'beneficiary_kind', 'beneficiary_key', 'approved_amount', 'paid_amount',
        'remaining_amount', 'reserved_amount', 'version', 'status', 'approved_by', 'approved_at', 'request_result_id'];

    /** @param array<string,mixed> $row
     * @return array<string,mixed>
     */
    public function project(array $row): array
    {
        foreach (self::HISTORICAL_FIELDS as $field) {
            Guard::check(array_key_exists($field, $row), 'REFUND_CREATION_FIELDS');
        }
        foreach (['id', 'source_id', 'site_id', 'approved_by', 'request_result_id'] as $field) {
            Guard::check(Guard::uuid($row[$field]), 'REFUND_CREATION_IDENTITY');
        }
        Guard::check($row['sale_id'] === null || Guard::uuid($row['sale_id']), 'REFUND_CREATION_IDENTITY');
        Guard::check(array_key_exists('settlement_correction_id', $row) && array_key_exists('return_financial_resolution_id', $row), 'REFUND_CREATION_TYPED_SOURCE');
        if ($row['source_type'] === 'CORRECTION') {
            Guard::check($row['settlement_correction_id'] === $row['source_id'] && $row['return_financial_resolution_id'] === null
                && Guard::uuid($row['correction_refund_source_id'])
                && (($row['receipt_kind'] === 'CHECKOUT' && Guard::uuid($row['sale_id']))
                    || ($row['receipt_kind'] === 'DEBT_COLLECTION' && $row['sale_id'] === null)), 'REFUND_CREATION_TYPED_SOURCE');
        } else {
            Guard::check($row['source_type'] === 'RETURN' && $row['return_financial_resolution_id'] === $row['source_id']
                && $row['settlement_correction_id'] === null && $row['correction_refund_source_id'] === null && $row['receipt_kind'] === null
                && Guard::uuid($row['sale_id']), 'REFUND_CREATION_TYPED_SOURCE');
        }
        Guard::check(($row['beneficiary_kind'] === 'CUSTOMER' && Guard::uuid($row['customer_id']) && $row['beneficiary_key'] === $row['customer_id'] && $row['recipient_reference'] === null)
            || ($row['beneficiary_kind'] === 'REFERENCE' && $row['customer_id'] === null && is_string($row['recipient_reference'])
                && trim($row['recipient_reference']) !== '' && $row['beneficiary_key'] === $row['recipient_reference']), 'REFUND_CREATION_BENEFICIARY');
        $approved = Guard::money($row['approved_amount']);
        $paid = Guard::money($row['paid_amount']);
        $remaining = Guard::money($row['remaining_amount']);
        $reserved = Guard::money($row['reserved_amount']);
        Guard::version($row['version']);
        Guard::check($approved->isPositive() && $paid->plus($remaining)->isEqualTo($approved) && $reserved->isLessThanOrEqualTo($remaining)
            && $row['status'] === ($remaining->isZero() ? 'SETTLED' : ($paid->isZero() ? 'APPROVED_PENDING_PAYOUT' : 'PARTIALLY_PAID')),
            'REFUND_CURRENT_PROJECTION');
        Guard::utc($row['approved_at']);
        $creation = array_intersect_key($row, array_fill_keys(self::HISTORICAL_FIELDS, true));
        $creation['paid_amount'] = '0';
        $creation['remaining_amount'] = $row['approved_amount'];
        $creation['reserved_amount'] = '0';
        $creation['version'] = 1;
        $creation['status'] = 'APPROVED_PENDING_PAYOUT';

        return $creation;
    }
}
