<?php

declare(strict_types=1);

namespace App\Modules\Payments\Corrections\Actions;

use App\Models\User;
use App\Modules\Identity\Access;
use App\Modules\Inventory\Queries\ReadSnapshot;
use App\Modules\Payments\Corrections\Data\CorrectionApprovalData;
use App\Modules\Payments\Corrections\Services\CorrectionPreparation;
use App\Modules\Payments\Corrections\Services\CorrectionPreviewPresentation;
use App\Modules\Payments\Corrections\Services\CorrectionPreviewToken;
use App\Modules\Payments\Corrections\Services\PrepareCorrectionDecision;
use App\Modules\Payments\PaymentRuntime;

final class PreviewCorrectionApproval
{
    public function __construct(private PaymentRuntime $runtime, private Access $access, private ReadSnapshot $snapshots,
        private PrepareCorrectionDecision $decisions, private CorrectionPreparation $preparation,
        private CorrectionPreviewToken $tokens, private CorrectionPreviewPresentation $presentation) {}

    /** @param array<string,mixed> $input
     * @return array<string,mixed>
     */
    public function handle(User $actor, array $input): array
    {
        $this->runtime->assertFull();
        $approval = CorrectionApprovalData::from($input);

        return $this->snapshots->run(function () use ($actor, $approval): array {
            ['source' => $source, 'request' => $request, 'context' => $context] = $this->decisions->prepare($actor, $approval);
            $plan = $this->preparation->prepare($actor, $request, $context, $source->version);
            if ($plan['new_refund'] !== null) {
                $this->access->authorize($actor, 'refund.approve', $source->site_id);
            }
            $token = $this->tokens->issue('APPROVAL', $actor->id, $context->shift->id, $approval->payload(),
                $context->source, $context->manifest($actor, $request), $plan);

            return ['correction_id' => $source->id, 'expected_version' => $source->version,
                ...$this->presentation->make($actor, $request, $context, $plan, $token)];
        });
    }
}
