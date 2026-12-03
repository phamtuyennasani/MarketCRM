<?php

declare(strict_types=1);

namespace App\Modules\Payments\Refunds\Services;

use App\Modules\Payments\Refunds\Data\PayoutCancellationData;
use App\Modules\Payments\Refunds\Data\PayoutConfirmationData;
use App\Modules\Payments\Refunds\Data\PayoutIntentData;
use App\Modules\Payments\Refunds\Data\RefundObligationSnapshot;
use App\Modules\Payments\Refunds\Support\RefundGuard as Guard;
use App\Support\Errors\DomainError;

final class PrepareRefundPayout
{
    // CREATE's prospective identity does not affect an amount or the reviewed plan.
    private const string PROSPECTIVE_INTENT = '00000000-0000-0000-0000-000000000000';

    public function __construct(private RefundPayoutFacts $facts, private RefundCalculations $calculations) {}

    /** @return array{facts:array<string,mixed>,command:array<string,mixed>,plan:array<string,mixed>} */
    public function make(RefundContext $context, PayoutIntentData|PayoutConfirmationData|PayoutCancellationData $input): array
    {
        Guard::check($context->source instanceof RefundObligationSnapshot && $context->reservations !== null, 'REFUND_POSTING_CONTEXT');
        $facts = $this->facts->make($context->source, $context->reservations);
        $values = $input->payload();
        $create = $input instanceof PayoutIntentData;
        $cancel = $input instanceof PayoutCancellationData;
        $intentId = $create ? self::PROSPECTIVE_INTENT : $values['payout_intent_id'];
        $intent = null;
        foreach ($facts['intents'] as $candidate) {
            if ($candidate['id'] === $intentId) {
                $intent = $candidate;
                break;
            }
        }
        if (! $create && $intent === null) {
            throw new DomainError('REFUND_INTENT_SCOPE_MISMATCH', 'Không tìm thấy lần giao tiền trong lịch sử đã đối soát.', 409);
        }
        if (! $cancel && $values['obligation_id'] !== $facts['obligation']['id']) {
            throw new DomainError('REFUND_INTENT_SCOPE_MISMATCH', 'Nghĩa vụ chi không khớp lần giao tiền.', 409);
        }
        $command = ['operation' => $create ? 'CREATE' : ($cancel ? 'CANCEL' : 'CONFIRM'), 'intent_id' => $intentId,
            'amount' => $create ? $values['amount'] : $intent['reserved_amount'],
            'actual_amount' => $input instanceof PayoutConfirmationData ? $values['amount'] : null, 'method' => 'CASH',
            'beneficiary_kind' => $facts['obligation']['beneficiary_kind'], 'beneficiary_key' => $facts['obligation']['beneficiary_key'],
            'expected_obligation_version' => $create ? $values['expected_version'] : $facts['obligation']['version'],
            'expected_cash_version' => $facts['cash']['version'], 'expected_intent_version' => $create ? null : $values['expected_version'],
            'confirmed_not_delivered' => $cancel, 'cancellation_reason' => $cancel ? $values['reason'] : null,
            'remainder_not_delivered' => $input instanceof PayoutConfirmationData ? $values['remainder_not_delivered'] : false,
            'remainder_reason' => $input instanceof PayoutConfirmationData ? $values['remainder_reason'] : null];

        return ['facts' => $facts, 'command' => $command, 'plan' => $this->calculations->payout($facts, $command)];
    }
}
