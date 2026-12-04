<?php

declare(strict_types=1);

namespace App\Modules\Sales\Actions;

use App\Models\User;
use App\Modules\Inventory\Queries\ReadSnapshot;
use App\Modules\Sales\Data\SaleCorrectionData;
use App\Modules\Sales\Services\SaleCorrectionPreparation;
use App\Modules\Sales\Services\SaleCorrectionToken;
use App\Support\Decimal\Money;
use Illuminate\Support\Facades\Validator;

final class PreviewSaleReturn
{
    public function __construct(private ReadSnapshot $reads, private SaleCorrectionPreparation $preparation, private SaleCorrectionToken $tokens) {}

    /** @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    public function handle(User $actor, string $saleId, array $input): array
    {
        Validator::make(['sale_id' => $saleId], ['sale_id' => ['required', 'uuid']])->validate();
        $data = SaleCorrectionData::from($input, 'RETURN');

        return $this->reads->run(function () use ($actor, $saleId, $data): array {
            $prepared = $this->preparation->prepare($actor, $saleId, 'RETURN', $data, connection: 'mysql_report');
            $known = array_column($prepared['state']['items'], null, 'sale_item_id');
            $lines = [];
            foreach ($prepared['allocation']['items'] as $line) {
                $source = $known[$line['sale_item_id']];
                $input = $data['lines'][$line['input_index']];
                $lines[] = [...$line, 'lot_code' => $source['lot_code'],
                    'product' => ['id' => $source['product_id'], 'code' => $source['product_code'], 'name' => $source['product_name']],
                    'waste_reason_id' => $input['waste_reason_id'], 'notes' => $input['notes']];
            }

            $response = ['site_id' => $data['site_id'], 'sale_id' => $saleId, 'expected_shift_id' => $prepared['shift']->id,
                'source_fingerprint' => $prepared['state']['source_fingerprint'], 'lines' => $lines, 'totals' => $prepared['allocation']['totals'],
                ...$this->tokens->issue($actor, $saleId, 'RETURN', $data, $prepared['snapshot'])];

            if (isset($prepared['snapshot']['financial_context']) && is_array($prepared['snapshot']['financial_context'])) {
                $response['debt_first_settlement'] = $this->debtFirstPreview(
                    $prepared['sale']->customer_id,
                    $prepared['sale']->code,
                    (string) $prepared['allocation']['totals']['total_effective_amount'],
                    $prepared['snapshot']['financial_context']['customer_account'] ?? null,
                    $data['recipient_reference'],
                );
            }

            return $response;
        });
    }

    /** @param array<string, mixed>|null $account
     * @return array<string, mixed>
     */
    private function debtFirstPreview(?string $customerId, string $saleCode, string $returnValue, ?array $account, ?string $recipientReference): array
    {
        $r = Money::of($returnValue);
        $d = Money::of($account !== null ? (string) $account['balance'] : '0');
        $c = $r->compareTo($d) <= 0 ? $r : $d;
        $f = $r->minus($c);
        $dAfter = $d->minus($c);
        $hasRefund = $f->isPositive();
        $beneficiaryKind = $hasRefund ? ($customerId !== null ? 'CUSTOMER' : 'REFERENCE') : null;
        $resolvedRecipient = $beneficiaryKind === 'REFERENCE'
            ? ($recipientReference ?? 'Khách lẻ - '.$saleCode)
            : null;

        return [
            'settlement_policy' => 'DEBT_FIRST',
            'return_value' => $r->toString(),
            'customer_id' => $customerId,
            'account_id' => $account['id'] ?? null,
            'account_version' => $account['version'] ?? null,
            'debt_before' => $d->toString(),
            'debt_cancel_amount' => $c->toString(),
            'refund_amount' => $f->toString(),
            'debt_after' => $dAfter->toString(),
            'requires_cash_payout' => $hasRefund,
            'beneficiary_kind' => $beneficiaryKind,
            'recipient_reference' => $resolvedRecipient,
        ];
    }
}
