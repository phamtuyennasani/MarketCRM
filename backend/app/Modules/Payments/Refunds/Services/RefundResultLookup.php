<?php

declare(strict_types=1);

namespace App\Modules\Payments\Refunds\Services;

use App\Models\RefundPayout;
use App\Models\RefundPayoutIntent;
use App\Models\RequestResult;
use App\Models\ReturnFinancialResolution;
use App\Models\User;
use App\Modules\Identity\Access;
use App\Modules\Inventory\Queries\ReadSnapshot;
use App\Modules\Payments\PaymentRuntime;
use App\Modules\Payments\Refunds\Data\RefundCommandResult;
use App\Modules\Payments\Refunds\Data\RefundTerminalPayload;
use App\Modules\Payments\Refunds\Support\RefundGuard as Guard;
use App\Support\Commands\CanonicalPayload;
use App\Support\Commands\CommandContext;
use App\Support\Errors\DomainError;
use Illuminate\Support\Facades\DB;

final class RefundResultLookup
{
    public const array OPERATIONS = [RefundCommandResult::REGISTER, RefundCommandResult::APPROVE,
        RefundCommandResult::CREATE_INTENT, RefundCommandResult::POST, RefundCommandResult::CANCEL];

    public function __construct(private PaymentRuntime $runtime, private Access $access, private ReadSnapshot $snapshots,
        private ReturnFinancialState $returns, private RefundObligationState $obligations) {}

    /** Current read rights only; runtime enablement and old write rights do not block history.
     * @param  array<string,mixed>  $result
     */
    public function authorizeResult(User $actor, CommandContext $command, array $result): void
    {
        $this->runtime->assertFull();
        $this->access->authorize($actor, 'payments.view', $command->siteId);
        $request = RequestResult::query()->where('operation', $command->operation)->where('request_key', $command->requestKey)
            ->where('actor_user_id', $actor->id)->where('site_id', $command->siteId)->first();
        [$type, $claimField, $actorField] = match ($command->operation) {
            RefundCommandResult::REGISTER => [ReturnFinancialResolution::class, 'create_request_result_id', 'created_by'],
            RefundCommandResult::APPROVE => [ReturnFinancialResolution::class, 'approve_request_result_id', 'approved_by'],
            RefundCommandResult::CREATE_INTENT => [RefundPayoutIntent::class, 'create_request_result_id', 'created_by'],
            RefundCommandResult::POST => [RefundPayout::class, 'request_result_id', 'cashier_id'],
            RefundCommandResult::CANCEL => [RefundPayoutIntent::class, 'finalize_request_result_id', 'cancelled_by'],
            default => throw $this->missing(),
        };
        $source = $type::query()->whereKey($result['document_id'] ?? '')->where('site_id', $command->siteId)
            ->when(DB::transactionLevel() > 0, fn ($query) => $query->lockForUpdate())->first();
        if (! $request || ! $source || $source->getAttribute($actorField) !== $actor->id || ($request->posted_at === null && DB::transactionLevel() < 1)
            || ! Guard::same($result, RefundCommandResult::fromSourceFacts($source->attributesToArray(), $command->operation))) {
            throw $this->missing();
        }
        $alias = $source->getAttribute($claimField) !== $request->id;
        if ($alias && (! in_array($command->operation, [RefundCommandResult::POST, RefundCommandResult::CANCEL], true)
            || ! hash_equals($request->payload_hash, (new CanonicalPayload)->hash(['site_id' => $command->siteId,
                'payload' => RefundTerminalPayload::fromSourceFacts($source->attributesToArray(), $command->operation)])))) {
            throw $this->missing();
        }
        if ($source instanceof ReturnFinancialResolution) {
            $this->access->authorize($actor, 'sales.view', $command->siteId);
        }
        if ($request->posted_at !== null || $alias) {
            if ($request->posted_at !== null && ($request->result_reference !== $source->id || ! is_array($request->result_payload) || ! Guard::same($request->result_payload, $result))) {
                throw $this->missing();
            }
            $this->snapshots->run(function () use ($source): void {
                if ($source instanceof ReturnFinancialResolution) {
                    $this->returns->read($source->id);
                } else {
                    $this->obligations->read($source->obligation_id);
                }
            });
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
