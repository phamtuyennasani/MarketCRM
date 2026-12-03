<?php

declare(strict_types=1);

namespace App\Modules\Payments\Actions;

use App\Models\User;
use App\Modules\Identity\Access;
use App\Modules\Inventory\Queries\ReadSnapshot;
use App\Modules\Payments\Data\DebtCollectionData;
use App\Modules\Payments\PaymentRuntime;
use App\Modules\Payments\Services\DebtCollectionToken;
use App\Modules\Payments\Services\PaymentContexts;
use App\Modules\Payments\Services\PrepareSettlement;

final class PreviewDebtCollection
{
    public function __construct(private PaymentRuntime $runtime, private Access $access, private ReadSnapshot $snapshots,
        private PaymentContexts $contexts, private PrepareSettlement $prepare, private DebtCollectionToken $tokens) {}

    /** @param array<string,mixed> $input
     * @return array<string,mixed>
     */
    public function handle(User $actor, array $input): array
    {
        $this->runtime->assertFull();
        $data = DebtCollectionData::from($input);
        $this->access->authorize($actor, 'payments.view', $data->siteId);

        return $this->snapshots->run(function () use ($actor, $data): array {
            $context = $this->contexts->collection($actor, $data->siteId, $data->shiftId, $data->customerId, connection: 'mysql_report');
            $plan = $this->prepare->collection($context, $data->amountTendered);
            $ready = $plan->retainedAmount !== '0';
            $money = $context->preview($plan);
            unset($money['operation']);

            return ['site_id' => $data->siteId, 'expected_shift_id' => $data->shiftId, 'customer_id' => $data->customerId,
                ...$money, 'payment_status' => $plan->paymentStatusAtCheckout, 'receipt_kind' => $plan->receiptKind(),
                'status' => $ready ? 'READY' : 'NO_COLLECTION', 'can_post' => $ready,
                ...($ready ? $this->tokens->issue($actor, $data, $context, $plan) : ['preview_token' => null, 'expires_at' => null])];
        });
    }
}
