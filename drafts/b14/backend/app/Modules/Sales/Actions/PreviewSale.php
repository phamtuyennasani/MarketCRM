<?php

declare(strict_types=1);

namespace App\Modules\Sales\Actions;

use App\Models\User;
use App\Modules\Inventory\Queries\ReadSnapshot;
use App\Modules\Payments\Contracts\CheckoutContextProvider;
use App\Modules\Payments\Services\PrepareSettlement;
use App\Modules\Sales\Data\SaleData;
use App\Modules\Sales\Services\SaleAllocation;
use App\Modules\Sales\Services\SalePreviewToken;

final class PreviewSale
{
    public function __construct(private ReadSnapshot $snapshot, private SaleAllocation $allocation, private SalePreviewToken $tokens,
        private CheckoutContextProvider $payments, private PrepareSettlement $settlements) {}

    /** @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    public function handle(User $actor, array $input): array
    {
        $data = SaleData::from($input);

        return $this->snapshot->run(function () use ($actor, $data): array {
            $context = $this->payments->prepare($actor, $data, connection: 'mysql_report');
            $prepared = $this->allocation->prepare($actor, $data, connection: 'mysql_report', cashPrepared: $context !== null);
            $settlement = $context === null ? null : $this->settlements->checkout($context, $data, $prepared['total_amount']);
            $settlementFacts = $context !== null && $settlement !== null ? $context->fingerprintFacts($settlement) : null;

            return ['site_id' => $data->siteId, 'expected_shift_id' => $data->shiftId, 'sale_kind' => $data->saleKind,
                'customer_id' => $data->customerId, 'groups' => $prepared['groups'], 'total_qty' => $prepared['total_qty'], 'total_amount' => $prepared['total_amount'],
                ...($context === null || $settlement === null ? [] : ['settlement' => $context->preview($settlement)]),
                ...$this->tokens->issue($actor, $data, $prepared['snapshot'], $settlementFacts, $context?->identityFacts())];
        });
    }
}
