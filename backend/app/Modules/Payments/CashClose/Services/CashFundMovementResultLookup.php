<?php

declare(strict_types=1);

namespace App\Modules\Payments\CashClose\Services;

use App\Models\CashFundMovement;
use App\Models\RequestResult;
use App\Models\User;
use App\Modules\Identity\Access;
use App\Modules\Inventory\Queries\ReadSnapshot;
use App\Modules\Payments\CashClose\Data\CashFundMovementResult as Results;
use App\Modules\Payments\PaymentRuntime;
use App\Modules\Payments\Refunds\Support\RefundGuard as Guard;
use App\Support\Commands\CommandContext;
use App\Support\Errors\DomainError;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;

final class CashFundMovementResultLookup
{
    public const array OPERATIONS = [Results::CREATE, Results::CONFIRM, Results::CANCEL];

    public function __construct(private PaymentRuntime $runtime, private Access $access,
        private CashFundMovementState $state, private ReadSnapshot $snapshots) {}

    public function authorize(User $actor, string $siteId, ?CashFundMovement $source = null): void
    {
        $this->runtime->assertFull();
        if ($this->access->allows($actor, 'cash.view', $siteId)) {
            return;
        }
        if ($source !== null && in_array($actor->id, [$source->giver_id, $source->recipient_id], true)
            && $this->access->allows($actor, 'cash.remit', $siteId)) {
            return;
        }
        throw new AuthorizationException('Bạn không còn quyền xem chứng từ giao tiền tại điểm này.');
    }

    /** @param array<string,mixed> $result */
    public function authorizeResult(User $actor, CommandContext $context, array $result): void
    {
        $source = CashFundMovement::query()->whereKey($result['document_id'] ?? '')->firstOrFail();
        $this->authorize($actor, $source->site_id, $source);
        $request = RequestResult::query()->where('operation', $context->operation)->where('request_key', $context->requestKey)->firstOrFail();
        if (DB::transactionLevel() > 0 && $request->posted_at === null) {
            $state = $this->state->assertPosting($source->id, $context);
            Guard::check(Guard::same($result, Results::fromSourceFacts($state->body['movement'], $context->operation)), 'CASH_MOVEMENT_RESULT_PROOF');

            return;
        }
        $this->read($actor, $context->operation, $source->site_id, $request->id, $result);
    }

    /** @param array<string,mixed> $result
     * @return array<string,mixed>
     */
    public function read(User $actor, string $operation, string $siteId, string $requestId, array $result): array
    {
        $source = CashFundMovement::query()->whereKey($result['document_id'] ?? '')->where('site_id', $siteId)->first();
        if ($source === null || ! in_array($operation, self::OPERATIONS, true)) {
            throw new DomainError('REQUEST_RESULT_NOT_FOUND', 'Chưa có kết quả xác định. Giữ mã yêu cầu để tra cứu.', 404);
        }
        $this->authorize($actor, $siteId, $source);
        $state = $this->snapshots->run(fn () => $this->state->read($source->id));
        $row = $state->body['movement'];
        $field = $operation === Results::CREATE ? 'create_request_result_id' : 'finalize_request_result_id';
        $owner = $operation === Results::CREATE ? $row['giver_id'] : $row['finalized_by'];
        $expected = Results::fromSourceFacts($row, $operation);
        Guard::check($row[$field] === $requestId && $owner === $actor->id && Guard::same($result, $expected), 'CASH_MOVEMENT_RESULT_PROOF');

        return $expected;
    }
}
