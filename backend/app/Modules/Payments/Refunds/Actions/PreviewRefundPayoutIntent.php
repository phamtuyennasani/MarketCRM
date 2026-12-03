<?php

declare(strict_types=1);

namespace App\Modules\Payments\Refunds\Actions;

use App\Models\User;
use App\Modules\Inventory\Queries\ReadSnapshot;
use App\Modules\Payments\PaymentRuntime;
use App\Modules\Payments\Refunds\Data\PayoutIntentData;
use App\Modules\Payments\Refunds\Services\PrepareRefundPayout;
use App\Modules\Payments\Refunds\Services\RefundContexts;
use App\Modules\Payments\Refunds\Services\RefundPreviewPresentation;
use App\Modules\Payments\Refunds\Services\RefundPreviewToken;

final class PreviewRefundPayoutIntent
{
    public function __construct(private PaymentRuntime $runtime, private ReadSnapshot $snapshots,
        private RefundContexts $contexts, private PrepareRefundPayout $preparation,
        private RefundPreviewToken $tokens, private RefundPreviewPresentation $presentation) {}

    /** @param array<string,mixed> $input
     * @return array<string,mixed>
     */
    public function handle(User $actor, array $input): array
    {
        $this->runtime->assertFull();
        $request = PayoutIntentData::from($input);

        return $this->snapshots->run(function () use ($actor, $request): array {
            $context = $this->contexts->intent($actor, $request);
            $prepared = $this->preparation->make($context, $request);
            $token = $this->tokens->issue('INTENT', $actor->id, $context->site->id, $request->values['obligation_id'],
                $context->shift->id, $request->payload(), $context->source->fingerprint, $context->manifest(), $prepared['plan']);

            return $this->presentation->intent($actor, $context, $request, $prepared['plan'], $token);
        });
    }
}
