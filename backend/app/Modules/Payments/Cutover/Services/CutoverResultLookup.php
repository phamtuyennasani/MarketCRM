<?php

declare(strict_types=1);

namespace App\Modules\Payments\Cutover\Services;

use App\Models\RequestResult;
use App\Models\User;
use App\Modules\Identity\Access;
use App\Modules\Inventory\Queries\ReadSnapshot;
use App\Modules\Payments\Cutover\Data\CutoverResults as Results;
use App\Modules\Payments\PaymentRuntime;
use App\Support\Commands\CanonicalPayload;
use App\Support\Commands\CommandContext;
use Illuminate\Support\Facades\DB;

final class CutoverResultLookup
{
    public const array OPERATIONS = [Results::PREPARE, Results::FREEZE, Results::ACTIVATE];

    public function __construct(private PaymentRuntime $runtime, private Access $access, private CutoverState $state,
        private ReadSnapshot $snapshots, private CanonicalPayload $canonical) {}

    public function authorize(User $actor, string $operation, string $siteId): void
    {
        $this->runtime->assertFull();
        CutoverState::check(in_array($operation, self::OPERATIONS, true), 'CUTOVER_OPERATION_INVALID');
        $this->access->authorize($actor, 'payments.cutover.manage', $siteId);
    }

    /** @param array<string,mixed> $result */
    public function authorizeResult(User $actor, CommandContext $context, array $result): void
    {
        $this->authorize($actor, $context->operation, $context->siteId ?? '');
        $request = RequestResult::query()->where('operation', $context->operation)->where('request_key', $context->requestKey)->firstOrFail();
        if (DB::transactionLevel() > 0 && $request->posted_at === null) {
            $state = $this->state->assertPosting($result['document_id'], $context);
            $expected = Results::fromSourceFacts($state['batch'], $context->operation, $state['setting']['version']);
            CutoverState::check($this->canonical->hash($result) === $this->canonical->hash($expected), 'CUTOVER_RESULT_PROOF');

            return;
        }
        $this->read($actor, $context->operation, $context->siteId ?? '', $request->id, $result);
    }

    /** @param array<string,mixed> $result
     * @return array<string,mixed> */
    public function read(User $actor, string $operation, string $siteId, string $requestId, array $result): array
    {
        $this->authorize($actor, $operation, $siteId);

        return $this->snapshots->run(function () use ($actor, $operation, $siteId, $requestId, $result): array {
            $this->authorize($actor, $operation, $siteId);
            $state = $this->state->read($result['document_id'] ?? '');
            $claims = array_values(array_filter($state['claims'], fn (array $claim): bool => $claim['operation'] === $operation));
            CutoverState::check($state['batch']['site_id'] === $siteId && count($claims) === 1 && $claims[0]['id'] === $requestId
                && $claims[0]['actor_user_id'] === $actor->id && is_array($claims[0]['result_payload'])
                && $this->canonical->hash($claims[0]['result_payload']) === $this->canonical->hash($result), 'CUTOVER_RESULT_PROOF');

            return $claims[0]['result_payload'];
        });
    }
}
