<?php

declare(strict_types=1);

namespace App\Modules\Cash\Actions;

use App\Models\CashSession;
use App\Models\CashSourceUse;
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

final class FundCashSession
{
    public const string OPERATION = 'cash.sessions.fund';

    public function __construct(private CommandRunner $commands, private CashAccess $access, private CashLocks $locks,
        private PostCashEvent $events, private AuditWriter $audit, private Clock $clock) {}

    /** @param array<string,mixed> $input
     * @return array<string,mixed>
     */
    public function handle(User $actor, string $requestKey, array $input): array
    {
        $this->access->assertFull();
        $data = CashData::funding($input);
        $this->access->authorize($actor, 'cash.view', $data['site_id']);
        $context = new CommandContext($actor->id, self::OPERATION, $requestKey, $data['site_id']);

        return $this->commands->run($context, $data, function () use ($actor, $data, $context): array {
            $this->access->authorize($actor, self::OPERATION, $data['site_id']);
            $this->locks->site($data['site_id']);
            $shift = $this->locks->shift($data['site_id'], $data['shift_id']);
            $session = $this->locks->session($shift, $data['cash_session_id']);
            $this->access->authorize($actor, self::OPERATION, $data['site_id']);
            $this->access->authorize($actor, 'cash.view', $data['site_id']);
            if ($session->version !== (int) $data['version']) {
                throw new DomainError('CASH_SESSION_VERSION_CONFLICT', 'Phiên quỹ đã thay đổi. Hãy đọc lại trước khi cấp tiền.');
            }
            $source = $this->locks->sources($session->site_id, [$data['cash_source_id']])->firstOrFail();
            if (! in_array($source->source_kind, ['MANAGER_FUNDING_RECEIPT', 'HANDOVER_RECEIPT'], true)
                || ($source->source_kind === 'HANDOVER_RECEIPT' && $source->receiver_id !== $actor->id)) {
                throw new DomainError('CASH_FUNDING_SOURCE_INVALID', 'Cấp giữa ca yêu cầu nguồn tiền dương đã xác nhận.');
            }
            if (CashSourceUse::query()->where('cash_source_id', $source->id)->exists()) {
                throw new DomainError('CASH_SOURCE_USED', 'Nguồn tiền đã được sử dụng.');
            }
            $use = CashSourceUse::query()->create([
                'cash_source_id' => $source->id, 'site_id' => $session->site_id, 'cash_session_id' => $session->id,
                'shift_id' => $session->shift_id, 'business_period_id' => $session->business_period_id, 'purpose' => 'FUNDING',
                'amount' => $source->confirmed_amount, 'status' => 'POSTING', 'cash_event_id' => null, 'actor_id' => $actor->id, 'posted_at' => $this->clock->now(),
            ]);
            $event = $this->events->post($actor, $session, 'FUNDING', 'CASH_SOURCE_USE', $use->id, $use->amount);
            $session->refresh();
            $result = [...CashQuery::sessionResult($session), 'cash_event_id' => $event->id, 'cash_source_use_id' => $use->id, 'cash_source_id' => $source->id,
                'funding_amount' => $use->amount];
            $this->audit->record($context, self::OPERATION, after: $result, documentId: $session->id);

            return $result;
        }, fn (array $result) => $this->access->result($actor, CashSession::query()->whereKey($result['document_id'])->firstOrFail()->site_id, self::OPERATION));
    }
}
