<?php

declare(strict_types=1);

namespace App\Modules\Payments\Refunds\Data;

final readonly class ReturnApprovalData
{
    /** @param array<string,mixed> $values */
    private function __construct(public array $values) {}

    /** @param array<string,mixed> $input */
    public static function from(array $input): self
    {
        $input = RefundInput::fields($input, ['schema', 'resolution_id', 'expected_version', 'expected_shift_id',
            'expected_effective_source_version', 'expected_account_version', 'confirmed_remaining_paid_amount',
            'confirmed_remaining_unpaid_amount', 'confirmed_paid_amount', 'confirmed_unpaid_amount', 'refund_amount',
            'debt_cancel_amount', 'reason', 'evidence_note'], ['evidence_receipt_ids' => [], 'opening_receivable_id' => null,
                'legacy_sale_unpaid_cap' => null, 'legacy_evidence_note' => null, 'recipient_reference' => null]);
        RefundInput::check($input['schema'] === 1);
        foreach (['resolution_id', 'expected_shift_id'] as $field) {
            RefundInput::uuid($input[$field]);
        }
        RefundInput::uuid($input['opening_receivable_id'], true);
        RefundInput::version($input['expected_version']);
        RefundInput::version($input['expected_account_version'], true);
        RefundInput::version($input['expected_effective_source_version'], true);
        foreach (['confirmed_remaining_paid_amount', 'confirmed_remaining_unpaid_amount', 'confirmed_paid_amount',
            'confirmed_unpaid_amount', 'refund_amount', 'debt_cancel_amount'] as $field) {
            RefundInput::money($input[$field]);
        }
        RefundInput::money($input['legacy_sale_unpaid_cap'], true);
        foreach (['reason', 'evidence_note'] as $field) {
            $input[$field] = RefundInput::text($input[$field]);
        }
        $input['legacy_evidence_note'] = RefundInput::text($input['legacy_evidence_note'], nullable: true);
        $input['recipient_reference'] = RefundInput::text($input['recipient_reference'], 191, true);
        $input['evidence_receipt_ids'] = RefundInput::receiptEvidence($input['evidence_receipt_ids']);

        return new self($input);
    }

    /** @return array<string,mixed> */
    public function payload(): array
    {
        return $this->values;
    }
}
