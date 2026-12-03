<?php

declare(strict_types=1);

namespace App\Modules\Payments\Refunds\Services;

use App\Models\User;
use App\Modules\Identity\Access;
use App\Modules\Payments\Refunds\Data\PayoutIntentData;
use App\Modules\Payments\Refunds\Data\RefundObligationSnapshot;
use App\Modules\Payments\Refunds\Data\ReturnApprovalData;
use App\Modules\Payments\Refunds\Data\ReturnResolutionSnapshot;
use LogicException;

/** Public allowlist. Private plans, source manifests and all cash aggregates stay on the server. */
final class RefundPreviewPresentation
{
    public function __construct(private Access $access, private RefundQuantityPresentation $quantities) {}

    /** @param array<string,mixed> $facts
     * @param  array<string,mixed>  $plan
     * @param  array{preview_token:string,expires_at:string}  $token
     * @return array<string,mixed>
     */
    public function resolution(User $actor, RefundContext $context, array $facts, array $plan, array $token, ReturnApprovalData $input): array
    {
        if (! $context->source instanceof ReturnResolutionSnapshot) {
            throw new LogicException('A return preview requires the proven resolution context.');
        }
        $customerRead = $this->access->allows($actor, 'customers.view', $context->site->id);
        $saleRead = $this->access->allows($actor, 'sales.view', $context->site->id);
        $source = $this->pick($facts['source'], ['kind', 'value', 'unresolved_value']);
        if ($saleRead) {
            $source['source_id'] = $context->source->body['resolution']['source_id'];
        }
        $sale = $this->pick($facts['sale'], ['kind', 'value', 'received_value', 'prior_refund_amount', 'prior_debt_cancel_amount']);
        if ($saleRead) {
            $sale['id'] = $facts['sale']['id'];
        }
        $payment = $this->pick($facts['payment'], ['mode', 'effective_paid', 'effective_credit', 'old_debt_collection']);
        if ($customerRead && $facts['payment']['mode'] === 'LEGACY_OPENING') {
            $payment += $this->pick($facts['payment'], ['evidenced_original_unpaid', 'prior_opening_cancellations']);
            $payment['opening'] = $this->pick($facts['payment']['opening'], ['id', 'amount']);
        }
        $account = null;
        if ($customerRead && $facts['account'] !== null) {
            $account = $this->pick($facts['account'], ['id', 'customer_id', 'balance', 'version']);
            $account['signed_amount'] = $plan['account_delta'];
            $account['balance_after'] = $plan['account_balance_after'];
        }
        $recipient = null;
        if ($plan['create_obligation']) {
            $customerId = $facts['sale']['customer_id'];
            $recipient = ['beneficiary_kind' => $customerId === null ? 'REFERENCE' : 'CUSTOMER'];
            if ($customerRead) {
                $recipient += $customerId === null ? ['recipient_reference' => $input->values['recipient_reference']]
                    : ['customer_id' => $customerId];
            }
        }

        return ['schema' => 1, 'site_id' => $context->site->id,
            'resolution_id' => $context->source->body['resolution']['id'], 'expected_version' => $facts['source']['version'],
            'expected_shift_id' => $context->shift->id, 'expected_account_version' => $facts['account']['version'] ?? null,
            'source' => $source, 'sale' => $sale, 'payment' => $payment,
            'confirmation' => $this->pick($facts['confirmation'], ['paid_total', 'unpaid_total', 'confirmed_paid_amount',
                'confirmed_unpaid_amount', 'refund_amount', 'debt_cancel_amount', 'reason', 'evidence_note']),
            'decision' => $this->pick($plan, ['refund_amount', 'debt_cancel_amount', 'status', 'obligation_amount',
                'sale_remaining_after', 'confirmed_paid_remaining', 'confirmed_unpaid_remaining']),
            'account' => $account, 'recipient' => $recipient,
            ...($saleRead ? ['quantities' => $this->quantities->read($context->source, $context->site->getConnectionName() ?? 'mysql_report')] : []),
            'permissions' => ['customers_view' => $customerRead, 'sales_view' => $saleRead],
            'preview_token' => $token['preview_token'], 'expires_at' => $token['expires_at']];
    }

    /** @param array<string,mixed> $plan
     * @param  array{preview_token:string,expires_at:string}  $token
     * @return array<string,mixed>
     */
    public function intent(User $actor, RefundContext $context, PayoutIntentData $input, array $plan, array $token): array
    {
        if (! $context->source instanceof RefundObligationSnapshot) {
            throw new LogicException('An intent preview requires the proven current obligation context.');
        }
        $customerRead = $this->access->allows($actor, 'customers.view', $context->site->id);
        $recipient = $this->pick($context->source->creation, ['beneficiary_kind']);
        if ($customerRead) {
            $recipient += $this->pick($context->source->creation, ['customer_id', 'recipient_reference']);
            $recipient['delivery_reference'] = $input->values['delivery_reference'];
        }

        return ['schema' => 1, 'site_id' => $context->site->id, 'obligation_id' => $context->source->current['id'],
            'expected_version' => $context->source->current['version'], 'expected_shift_id' => $context->shift->id,
            'obligation' => $this->pick($context->source->current, ['approved_amount', 'paid_amount', 'remaining_amount',
                'reserved_amount', 'available_amount', 'status']), 'recipient' => $recipient,
            'proposed_amount' => $input->values['amount'], 'method' => 'CASH',
            'decision' => $this->pick($plan, ['intent_status_after', 'reserved_amount_after', 'available_amount_after']),
            'permissions' => ['customers_view' => $customerRead],
            'preview_token' => $token['preview_token'], 'expires_at' => $token['expires_at']];
    }

    /** @param array<string,mixed> $row
     * @param  list<string>  $keys
     * @return array<string,mixed>
     */
    private function pick(array $row, array $keys): array
    {
        return array_intersect_key($row, array_flip($keys));
    }
}
