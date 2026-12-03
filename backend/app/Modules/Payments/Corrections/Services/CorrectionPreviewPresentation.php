<?php

declare(strict_types=1);

namespace App\Modules\Payments\Corrections\Services;

use App\Models\User;
use App\Modules\Identity\Access;
use App\Modules\Payments\Corrections\Data\CorrectionRequestData;

/** Explicit public allowlist: private context, plan limits and aggregate cash never leave the server. */
final class CorrectionPreviewPresentation
{
    public function __construct(private Access $access) {}

    /** @param array<string,mixed> $plan
     * @param  array{preview_token:string,expires_at:string}  $token
     * @return array<string,mixed>
     */
    public function make(User $actor, CorrectionRequestData $request, CorrectionContext $context, array $plan, array $token): array
    {
        $customerDetails = $this->access->allows($actor, 'customers.view', $context->site->id);
        $segments = [];
        foreach ($plan['groups'] as $group) {
            $segments[] = $this->party(array_intersect_key($group, array_flip(['kind', 'amount', 'customer_id', 'account_id',
                'beneficiary_kind', 'beneficiary_key', 'recipient_reference', 'parent_segment_id'])), $customerDetails);
        }
        $effects = array_map(fn (array $row): array => $this->party(array_intersect_key($row, array_flip([
            'kind', 'account_id', 'customer_id', 'signed_amount', 'balance_before', 'balance_after',
            'version_before', 'version_after', 'sequence_before', 'sequence_after',
        ])), $customerDetails), $plan['effects']);
        $refund = $plan['new_refund'] === null ? null : $this->party(array_intersect_key($plan['new_refund'], array_flip([
            'kind', 'amount', 'customer_id', 'beneficiary_kind', 'beneficiary_key', 'recipient_reference',
        ])), $customerDetails);

        return ['receipt_id' => $context->receipt->id, 'site_id' => $context->site->id,
            'kind' => $request->values['kind'], 'source_version' => $context->source->body['source_version'],
            'expected_shift_id' => $context->shift->id, 'before' => $context->source->body['money'], 'after' => $plan['money'],
            'effective_attributions' => $segments, 'account_effects' => $effects, 'new_refund' => $refund,
            'cash_projection' => ['applied' => $plan['cash_projection_applied'], 'delta' => $plan['retained_delta']], ...$token];
    }

    /** @param array<string,mixed> $row
     * @return array<string,mixed>
     */
    private function party(array $row, bool $customerDetails): array
    {
        if (! $customerDetails) {
            unset($row['customer_id'], $row['account_id']);
            if (($row['beneficiary_kind'] ?? null) === 'CUSTOMER') {
                unset($row['beneficiary_key']);
            }
        }

        return $row;
    }
}
