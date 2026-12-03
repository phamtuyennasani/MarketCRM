<?php

declare(strict_types=1);

namespace App\Modules\Cash\Actions;

use App\Models\CashSource;
use App\Models\RequestResult;
use App\Models\User;
use App\Modules\Audit\AuditWriter;
use App\Modules\Cash\CashAccess;
use App\Modules\Cash\CashLocks;
use App\Modules\Cash\Data\CashData;
use App\Modules\Cash\Queries\CashQuery;
use App\Support\Clock\Clock;
use App\Support\Commands\CommandContext;
use App\Support\Commands\CommandRunner;
use App\Support\Errors\DomainError;
use Illuminate\Auth\Access\AuthorizationException;

final class ConfirmCashSource
{
    public const string OPERATION = 'cash.sources.confirm';

    public function __construct(private CommandRunner $commands, private CashAccess $access, private CashLocks $locks, private AuditWriter $audit, private Clock $clock) {}

    /** @param array<string,mixed> $input
     * @return array<string,mixed>
     */
    public function handle(User $actor, string $requestKey, array $input): array
    {
        $this->access->assertFull();
        $data = CashData::source($input);
        $context = new CommandContext($actor->id, self::OPERATION, $requestKey, $data['site_id']);

        return $this->commands->run($context, $data, function () use ($actor, $data, $context): array {
            $this->access->authorize($actor, self::OPERATION, $data['site_id']);
            $this->locks->site($data['site_id'], false);
            $this->access->authorize($actor, self::OPERATION, $data['site_id']);
            if ($actor->id !== $data['receiver_id']) {
                throw new AuthorizationException('Người nhận phải tự xác nhận tiền thực nhận.');
            }
            $this->locks->assignedActor($data['giver_id'], $data['site_id']);
            $this->locks->assignedActor($data['receiver_id'], $data['site_id']);
            if (CashSource::query()->where('site_id', $data['site_id'])->where('code', $data['code'])->exists()) {
                throw new DomainError('CASH_SOURCE_CODE_EXISTS', 'Mã nguồn tiền đã được sử dụng tại điểm.');
            }
            $request = RequestResult::query()->where('operation', $context->operation)->where('request_key', $context->requestKey)->firstOrFail();
            $source = CashSource::query()->create([
                ...$data, 'source_kind' => 'MANAGER_FUNDING_RECEIPT', 'confirmed_by' => $actor->id,
                'confirmed_at' => $this->clock->now(), 'status' => 'CONFIRMED', 'version' => 1, 'request_result_id' => $request->id,
                'intended_shift_id' => null, 'intended_business_period_id' => null,
            ]);
            $result = CashQuery::sourceResult($source);
            $this->audit->record($context, self::OPERATION, after: $result, documentId: $source->id);

            return $result;
        }, fn (array $result) => $this->access->result($actor, CashSource::query()->whereKey($result['document_id'])->firstOrFail()->site_id, self::OPERATION));
    }
}
