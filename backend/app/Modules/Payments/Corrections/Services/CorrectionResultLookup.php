<?php

declare(strict_types=1);

namespace App\Modules\Payments\Corrections\Services;

use App\Models\RequestResult;
use App\Models\SettlementCorrection;
use App\Models\User;
use App\Modules\Identity\Access;
use App\Modules\Inventory\Queries\ReadSnapshot;
use App\Modules\Payments\Corrections\Sources\CorrectionSourceProof;
use App\Modules\Payments\PaymentRuntime;
use App\Support\Commands\CommandContext;
use App\Support\Errors\DomainError;
use Illuminate\Support\Facades\DB;

final class CorrectionResultLookup
{
    public const array OPERATIONS = [CorrectionSourceProof::CREATE, CorrectionSourceProof::APPROVE, CorrectionSourceProof::REJECT];

    public function __construct(private PaymentRuntime $runtime, private Access $access, private ReadSnapshot $snapshots,
        private EffectiveReceiptState $effective, private CorrectionResults $results) {}

    /** @param array<string,mixed> $result */
    public function authorizeResult(User $actor, CommandContext $command, array $result): void
    {
        $this->runtime->assertFull();
        $this->access->authorize($actor, 'payments.view', $command->siteId);
        $request = RequestResult::query()->where('operation', $command->operation)->where('request_key', $command->requestKey)
            ->where('actor_user_id', $actor->id)->where('site_id', $command->siteId)->first();
        $source = SettlementCorrection::query()->whereKey($result['document_id'] ?? '')->where('site_id', $command->siteId)->first();
        [$field, $actorField] = match ($command->operation) {
            CorrectionSourceProof::CREATE => ['create_request_result_id', 'requested_by'],
            CorrectionSourceProof::APPROVE => ['approve_request_result_id', 'approved_by'],
            CorrectionSourceProof::REJECT => ['reject_request_result_id', 'rejected_by'],
            default => throw $this->missing(),
        };
        if (! $request || ! $source || $source->getAttribute($field) !== $request->id || $source->getAttribute($actorField) !== $actor->id
            || ($request->posted_at === null && DB::transactionLevel() < 1)) {
            throw $this->missing();
        }
        $expected = $this->results->make($source, $command->operation);
        if (array_diff_key($result, $expected) !== [] || count($result) !== count($expected)) {
            throw $this->missing();
        }
        foreach ($expected as $key => $value) {
            if (! array_key_exists($key, $result) || $result[$key] !== $value) {
                throw $this->missing();
            }
        }
        if ($request->posted_at !== null) {
            if ($request->result_reference !== $source->id) {
                throw $this->missing();
            }
            $this->snapshots->run(fn () => $this->effective->read($source->receipt_id, 'mysql_report'));
        }
    }

    /** @param array<string,mixed> $result
     * @return array<string,mixed>
     */
    public function read(User $actor, string $operation, string $siteId, string $requestId, array $result): array
    {
        $this->runtime->assertFull();
        $this->access->authorize($actor, 'payments.view', $siteId);
        $request = RequestResult::query()->whereKey($requestId)->where('operation', $operation)->where('site_id', $siteId)
            ->where('actor_user_id', $actor->id)->whereNotNull('posted_at')->first();
        if (! $request) {
            throw $this->missing();
        }
        $this->authorizeResult($actor, new CommandContext($actor->id, $operation, $request->request_key, $siteId), $result);

        return $result;
    }

    private function missing(): DomainError
    {
        return new DomainError('REQUEST_RESULT_NOT_FOUND', 'Chưa tìm thấy kết quả xác định. Giữ mã yêu cầu để tra lại.', 404);
    }
}
