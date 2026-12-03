<?php

declare(strict_types=1);

namespace App\Modules\Payments\Refunds\Data;

use App\Modules\Payments\Refunds\Support\RefundGuard as Guard;
use LogicException;

/** Common historical result allowlist for writers, replay and typed claim proof. */
final class RefundCommandResult
{
    public const string REGISTER = 'payments.return-resolutions.register';

    public const string APPROVE = 'payments.return-resolutions.approve';

    public const string CREATE_INTENT = 'payments.refund-payout-intents.create';

    public const string POST = 'payments.refund-payouts.post';

    public const string CANCEL = 'payments.refund-payout-intents.cancel';

    /** @param array<string,mixed> $source
     * @return array<string,mixed>
     */
    public static function fromSourceFacts(array $source, string $operation): array
    {
        Guard::check(Guard::uuid($source['id'] ?? null) && Guard::uuid($source['site_id'] ?? null) && is_string($source['code'] ?? null)
            && trim($source['code']) !== '' && strlen($source['code']) <= 64, 'REFUND_RESULT_IDENTITY');
        $type = match ($operation) {
            self::REGISTER, self::APPROVE => 'RETURN_FINANCIAL_RESOLUTION',
            self::CREATE_INTENT, self::CANCEL => 'REFUND_PAYOUT_INTENT',
            self::POST => 'REFUND_PAYOUT',
            default => throw new LogicException('Unsupported internal refund result operation.'),
        };
        $result = ['schema' => 1, 'operation' => $operation, 'document_id' => $source['id'], 'document_type' => $type, 'site_id' => $source['site_id'], 'code' => $source['code']];
        if (in_array($operation, [self::REGISTER, self::APPROVE], true)) {
            Guard::check(in_array($source['source_kind'] ?? null, ['RETURN', 'VOID'], true) && Guard::uuid($source['source_id'] ?? null)
                && in_array($source['status'] ?? null, ['PENDING_REVIEW', 'POSTING', 'APPROVED_PENDING_PAYOUT', 'SETTLED'], true)
                && in_array($source['version'] ?? null, [1, 2], true), 'REFUND_RESULT_SOURCE');
            $result += ['source_kind' => $source['source_kind'], 'source_id' => $source['source_id']];
            if ($operation === self::REGISTER) {
                return [...$result, 'status' => 'PENDING_REVIEW', 'version' => 1];
            }
            $f = Guard::money($source['refund_amount'] ?? null);
            $c = Guard::money($source['debt_cancel_amount'] ?? null);
            Guard::check($source['version'] === 2 && $source['status'] === ($f->isZero() ? 'SETTLED' : 'APPROVED_PENDING_PAYOUT')
                && $f->plus($c)->isEqualTo(Guard::money($source['return_value'] ?? null)), 'REFUND_RESULT_APPROVAL');
            Guard::check(array_key_exists('refund_obligation_id', $source) && array_key_exists('debt_entry_id', $source)
                && ($f->isZero() ? $source['refund_obligation_id'] === null : Guard::uuid($source['refund_obligation_id']))
                && ($c->isZero() ? $source['debt_entry_id'] === null : Guard::uuid($source['debt_entry_id'])), 'REFUND_RESULT_BACKLINK');

            return [...$result, 'status' => $source['status'], 'version' => 2, 'refund_amount' => (string) $f,
                'debt_cancel_amount' => (string) $c, 'refund_obligation_id' => $source['refund_obligation_id'], 'debt_entry_id' => $source['debt_entry_id']];
        }
        Guard::check(Guard::uuid($source['obligation_id'] ?? null), 'REFUND_RESULT_OBLIGATION');
        $amount = Guard::money($source['amount'] ?? null);
        Guard::check($amount->isPositive(), 'REFUND_RESULT_AMOUNT');
        if ($operation === self::POST) {
            Guard::check(($source['status'] ?? null) === 'POSTED' && Guard::uuid($source['payout_intent_id'] ?? null)
                && Guard::uuid($source['cash_event_id'] ?? null), 'REFUND_RESULT_PAYOUT');

            return [...$result, 'obligation_id' => $source['obligation_id'], 'payout_intent_id' => $source['payout_intent_id'],
                'status' => 'POSTED', 'amount' => (string) $amount, 'cash_event_id' => $source['cash_event_id']];
        }
        Guard::check(Guard::uuid($source['cash_session_id'] ?? null) && in_array($source['status'] ?? null, ['PENDING_CONFIRMATION', 'POSTED', 'CANCELLED'], true)
            && in_array($source['version'] ?? null, [1, 2], true), 'REFUND_RESULT_INTENT');
        if ($operation === self::CANCEL) {
            Guard::check($source['status'] === 'CANCELLED' && $source['version'] === 2, 'REFUND_RESULT_CANCEL');
        }

        return [...$result, 'obligation_id' => $source['obligation_id'],
            'status' => $operation === self::CANCEL ? 'CANCELLED' : 'PENDING_CONFIRMATION', 'version' => $operation === self::CANCEL ? 2 : 1,
            'amount' => (string) $amount, 'cash_session_id' => $source['cash_session_id']];
    }
}
