<?php

declare(strict_types=1);

namespace App\Modules\Payments\Corrections\Actions;

use App\Models\User;
use App\Modules\Inventory\Queries\ReadSnapshot;
use App\Modules\Payments\Corrections\Data\CorrectionRequestData;
use App\Modules\Payments\Corrections\Services\CorrectionContexts;
use App\Modules\Payments\Corrections\Services\CorrectionPreparation;
use App\Modules\Payments\Corrections\Services\CorrectionPreviewPresentation;
use App\Modules\Payments\Corrections\Services\CorrectionPreviewToken;
use App\Modules\Payments\PaymentRuntime;

final class PreviewSettlementCorrection
{
    public function __construct(private PaymentRuntime $runtime, private ReadSnapshot $snapshots,
        private CorrectionContexts $contexts, private CorrectionPreparation $preparation,
        private CorrectionPreviewToken $tokens, private CorrectionPreviewPresentation $presentation) {}

    /** @param array<string,mixed> $input
     * @return array<string,mixed>
     */
    public function handle(User $actor, array $input): array
    {
        $this->runtime->assertFull();
        $request = CorrectionRequestData::from($input);

        return $this->snapshots->run(function () use ($actor, $request): array {
            $context = $this->contexts->prepare($actor, $request);
            $plan = $this->preparation->prepare($actor, $request, $context);
            $token = $this->tokens->issue('REQUEST', $actor->id, $context->shift->id, $request->payload(),
                $context->source, $context->manifest($actor, $request), $plan);

            return $this->presentation->make($actor, $request, $context, $plan, $token);
        });
    }
}
