<?php

declare(strict_types=1);

namespace App\Modules\Payments\CashClose\Services;

use App\Modules\Payments\CashClose\Support\CashCloseGuard as Guard;
use App\Support\Commands\CanonicalPayload;
use App\Support\Commands\CommandContext;
use Illuminate\Support\Facades\DB;

/** A pending exception is restricted to the actual operation/key/actor/site of the outer command. */
final class CashCloseClaims
{
    private const OPERATIONS = ['inventory.stock-count.begin', 'inventory.stock-count.cancel', 'shifts.close',
        'cash.counts.save', 'cash.counts.submit', 'cash.counts.return', 'cash.counts.approve',
        'cash.handovers.create', 'cash.handovers.save', 'cash.handovers.send', 'cash.handovers.release',
        'cash.handovers.receive', 'cash.handovers.dispute', 'cash.handovers.resolve'];

    public function __construct(private CashCloseRows $rows, private CanonicalPayload $canonical) {}

    public function id(CommandContext $context): string
    {
        Guard::check(in_array($context->operation, self::OPERATIONS, true), 'CASH_CLOSE_CLAIM_OPERATION');
        $row = DB::table('request_results')->where('operation', $context->operation)->where('request_key', $context->requestKey)->lockForUpdate()->first();
        Guard::check($row !== null && $row->actor_user_id === $context->actorUserId && $row->site_id === $context->siteId
            && $row->posted_at === null && $row->result_payload === null && $row->result_reference === null, 'CASH_CLOSE_CURRENT_CLAIM');
        if ($row === null) {
            throw new \LogicException('Claim checked above.');
        }

        return $row->id;
    }

    /** @param array<string,mixed> $payload
     * @param  array<string,mixed>  $result
     * @return array<string,mixed>
     */
    public function manifest(CommandContext $context, array $payload, array $result): array
    {
        return ['operation' => $context->operation, 'actor_id' => $context->actorUserId, 'payload' => $payload, 'result' => $result];
    }

    /** @param array<string,mixed> $manifest */
    public function verify(string $id, string $site, array $manifest, string $connection, bool $lock = false, ?CommandContext $context = null): void
    {
        $row = $this->rows->row('request_results', $id, $connection, $lock);
        $operation = $manifest['operation'] ?? null;
        $actor = $manifest['actor_id'] ?? null;
        $payload = $manifest['payload'] ?? null;
        $result = $manifest['result'] ?? null;
        Guard::check(in_array($operation, self::OPERATIONS, true) && is_string($actor) && is_array($payload) && is_array($result), 'CASH_CLOSE_CLAIM_MANIFEST');
        if (! is_array($payload) || ! is_array($result)) {
            throw new \LogicException('Manifest checked above.');
        }
        Guard::check($row['site_id'] === $site && $row['actor_user_id'] === $actor && $row['operation'] === $operation
            && hash_equals($row['payload_hash'], $this->canonical->hash(['site_id' => $site, 'payload' => $payload])), 'CASH_CLOSE_CLAIM_BINDING');
        $pending = $row['posted_at'] === null;
        if ($pending) {
            Guard::check($context !== null && $row['operation'] === $context->operation && $row['request_key'] === $context->requestKey
                && $row['actor_user_id'] === $context->actorUserId && $row['site_id'] === $context->siteId
                && $row['result_reference'] === null && $row['result_payload'] === null, 'CASH_CLOSE_PENDING_CLAIM');
        } else {
            Guard::check($row['result_reference'] === ($result['document_id'] ?? null)
                && is_array($row['result_payload']) && $this->canonical->hash($row['result_payload']) === $this->canonical->hash($result), 'CASH_CLOSE_RESULT_BINDING');
        }
    }

    /** @param array<string,mixed> $row
     * @return array<string,mixed>
     */
    public static function result(array $row): array
    {
        return ['document_id' => $row['id'], 'status' => $row['status'], 'version' => $row['version'], 'site_id' => $row['site_id']];
    }
}
