<?php

declare(strict_types=1);

namespace App\Modules\Payments\Refunds\Actions;

use App\Models\User;
use App\Modules\Inventory\Queries\ReadSnapshot;
use App\Modules\Payments\PaymentRuntime;
use App\Modules\Payments\Refunds\Data\ReturnApprovalData;
use App\Modules\Payments\Refunds\Data\ReturnResolutionSnapshot;
use App\Modules\Payments\Refunds\Services\PrepareReturnResolutionFacts;
use App\Modules\Payments\Refunds\Services\RefundCalculations;
use App\Modules\Payments\Refunds\Services\RefundContexts;
use App\Modules\Payments\Refunds\Services\RefundPreviewPresentation;
use App\Modules\Payments\Refunds\Services\RefundPreviewToken;
use App\Modules\Payments\Refunds\Support\RefundGuard as Guard;

final class PreviewReturnResolution
{
    public function __construct(private PaymentRuntime $runtime, private ReadSnapshot $snapshots,
        private RefundContexts $contexts, private PrepareReturnResolutionFacts $facts,
        private RefundCalculations $calculations, private RefundPreviewToken $tokens, private RefundPreviewPresentation $presentation) {}

    /** @param array<string,mixed> $input
     * @return array<string,mixed>
     */
    public function handle(User $actor, array $input): array
    {
        $this->runtime->assertFull();
        $approval = ReturnApprovalData::from($input);

        return $this->snapshots->run(function () use ($actor, $approval): array {
            $context = $this->contexts->approval($actor, $approval);
            Guard::check($context->source instanceof ReturnResolutionSnapshot, 'REFUND_POSTING_CONTEXT');
            $facts = $this->facts->make($context->source, $approval);
            $plan = $this->calculations->resolution($facts);
            $token = $this->tokens->issue('APPROVAL', $actor->id, $context->site->id, $approval->values['resolution_id'],
                $context->shift->id, $approval->payload(), $context->source->fingerprint, $context->manifest(), $plan);

            return $this->presentation->resolution($actor, $context, $facts, $plan, $token, $approval);
        });
    }
}
