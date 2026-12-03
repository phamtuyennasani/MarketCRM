<?php

declare(strict_types=1);

namespace App\Modules\Payments\Actions;

use App\Models\PaymentReceipt;
use App\Models\RequestResult;
use App\Models\User;
use App\Modules\Audit\AuditWriter;
use App\Modules\Identity\Access;
use App\Modules\Payments\Data\DebtCollectionData;
use App\Modules\Payments\FinancialResultLookup;
use App\Modules\Payments\PaymentRuntime;
use App\Modules\Payments\Services\DebtCollectionToken;
use App\Modules\Payments\Services\PaymentContexts;
use App\Modules\Payments\Services\PrepareSettlement;
use App\Support\Commands\CommandContext;
use App\Support\Commands\CommandRunner;
use App\Support\Errors\DomainError;
use Illuminate\Validation\ValidationException;

final class CollectDebt
{
    public const string OPERATION = 'payments.debt-collections.post';

    public function __construct(private PaymentRuntime $runtime, private Access $access, private CommandRunner $commands,
        private PaymentContexts $contexts, private PrepareSettlement $prepare, private DebtCollectionToken $tokens,
        private PostSettlement $posting, private AuditWriter $audit, private FinancialResultLookup $results) {}

    /** @param array<string,mixed> $input
     * @return array<string,mixed>
     */
    public function handle(User $actor, string $requestKey, array $input): array
    {
        $this->runtime->assertFull();
        $data = DebtCollectionData::from($input, posting: true);
        // Only current read permission precedes Runner: a historical replay must not need today's write/readiness/token validity.
        $this->access->authorize($actor, 'payments.view', $data->siteId);
        $command = new CommandContext($actor->id, self::OPERATION, $requestKey, $data->siteId);

        return $this->commands->run($command, [...$data->payload(), 'preview_token' => $data->previewToken], function () use ($actor, $data, $command): array {
            $context = $this->contexts->collection($actor, $data->siteId, $data->shiftId, $data->customerId, lock: true);
            if ($data->previewToken !== null) {
                $this->tokens->confirmContext($actor, $data, $context);
            } elseif ($data->amountTendered === '0' || $context->debtBefore === '0') {
                throw new DomainError('NOTHING_TO_COLLECT', 'Không có khoản nợ cần thu hoặc tiền khách đưa bằng 0; chưa ghi phiếu thu.', 409);
            } else {
                throw ValidationException::withMessages(['preview_token' => 'Xem và xác nhận bản tính trước khi ghi khoản thu nợ.']);
            }
            $plan = $this->prepare->collection($context, $data->amountTendered);
            if ($plan->retainedAmount === '0') {
                throw new DomainError('NOTHING_TO_COLLECT', 'Không có khoản nợ cần thu hoặc tiền khách đưa bằng 0; chưa ghi phiếu thu.', 409);
            }
            $fingerprint = $this->tokens->confirm($actor, $data, $context, $plan);
            $receipt = $this->posting->stageCollection($actor, $command, $context, $plan, $data->code, $data->notes);
            $result = $this->posting->finishCollection($actor, $receipt);
            $this->audit->record($command, 'payments.debt-collections.posted', after: [...$result, 'preview_fingerprint' => $fingerprint], documentId: $receipt->id);

            return $result;
        }, fn (array $result) => $this->authorizeResult($actor, $command, $result));
    }

    /** Replay checks current read/scope only, with no active-mode, OPEN, write or token checks.
     * @param  array<string,mixed>  $result
     */
    private function authorizeResult(User $actor, CommandContext $command, array $result): void
    {
        $this->access->authorize($actor, 'payments.view', $command->siteId);
        $receipt = PaymentReceipt::query()->whereKey($result['document_id'] ?? '')->where('site_id', $command->siteId)
            ->where('posted_by', $actor->id)->where('kind', 'DEBT_COLLECTION')->where('status', 'POSTED')->whereNull('sale_id')->first();
        $request = RequestResult::query()->where('operation', self::OPERATION)->where('request_key', $command->requestKey)
            ->where('actor_user_id', $actor->id)->where('site_id', $command->siteId)->first();
        if (! $receipt || ! $request || $receipt->request_result_id !== $request->id || ($result['type'] ?? null) !== 'PAYMENT_RECEIPT'
            || ($result['site_id'] ?? null) !== $command->siteId || ($result['receipt_id'] ?? null) !== $receipt->id
            || ($result['account_id'] ?? null) !== $receipt->account_id || array_intersect(['posted_balance', 'cash_before', 'cash_after'], array_keys($result)) !== []) {
            throw new DomainError('REQUEST_RESULT_NOT_FOUND', 'Chưa tìm thấy kết quả xác định. Giữ mã yêu cầu để thử lại.', 404);
        }
        if ($request->posted_at !== null) {
            // Replay must prove the persisted amounts and typed graph just like
            // result lookup. A pending claim is already checked by the finalizer.
            $safe = $this->results->read($actor, self::OPERATION, $command->siteId, $request->id, $result);
            if (array_diff_key($result, $safe) !== []) {
                throw new DomainError('REQUEST_RESULT_NOT_FOUND', 'Kết quả yêu cầu không khớp phiếu thu đã ghi sổ.', 404);
            }
        }
    }
}
